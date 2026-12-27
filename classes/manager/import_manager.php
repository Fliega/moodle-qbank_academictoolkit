<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace qbank_academictoolkit\manager;

use qbank_academictoolkit\event\import_completed;
use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/format.php');

/**
 * Smart import: parse a GIFT or Moodle XML file, lint and check for duplicates
 * before anything is saved, then import through the core pipeline.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_manager {
    /** @var string[] Supported formats. */
    public const FORMATS = ['gift', 'xml'];

    /**
     * Create a format object.
     *
     * @param string $format
     * @return \qformat_default
     */
    protected static function format(string $format): \qformat_default {
        global $CFG;
        if (!in_array($format, self::FORMATS, true)) {
            throw new \moodle_exception('errorformat', toolkit::COMPONENT);
        }
        require_once($CFG->dirroot . "/question/format/{$format}/format.php");
        $class = 'qformat_' . $format;
        return new $class();
    }

    /**
     * Read a file the way the core import does, without saving anything.
     *
     * The base class keeps both steps protected and only some formats make them public.
     *
     * @param \qformat_default $qformat
     * @param string $path file on disk
     * @return \stdClass[] parsed questions
     */
    protected static function read_questions(\qformat_default $qformat, string $path): array {
        if (!filesize($path)) {
            return [];
        }
        $lines = (new \ReflectionMethod($qformat, 'readdata'))->invoke($qformat, $path);
        return $lines ? ((new \ReflectionMethod($qformat, 'readquestions'))->invoke($qformat, $lines) ?: []) : [];
    }

    /**
     * Parse a file and report lint findings and near duplicates for each item.
     *
     * @param string $path file on disk
     * @param string $format gift or xml
     * @param \context $bankcontext
     * @return array list of items: name, qtype, status, issues, duplicates
     */
    public static function preview(string $path, string $format, \context $bankcontext): array {
        global $COURSE;
        $qformat = self::format($format);
        $qformat->setCourse($COURSE);
        $qformat->setContexts([$bankcontext]);
        $qformat->set_display_progress(false);
        ob_start();
        try {
            $questions = self::read_questions($qformat, $path);
        } finally {
            ob_end_clean();
        }
        if (!$questions) {
            throw new \moodle_exception('errorimportempty', toolkit::COMPONENT);
        }

        $profile = profile_manager::get_profile($bankcontext);
        $linter = new linter_engine($profile->thresholds);
        $threshold = ((int)(get_config(toolkit::COMPONENT, 'duplicatethreshold') ?: 85)) / 100;
        $questions = array_filter($questions, fn($q) => ($q->qtype ?? '') !== 'category');
        $texts = array_map(
            fn($q) => is_array($q->questiontext ?? null) ? ($q->questiontext['text'] ?? '') : (string)($q->questiontext ?? ''),
            $questions
        );
        $duplicates = duplicate_detector::find_similar_many($texts, [$bankcontext->id], $threshold);
        $items = [];
        foreach ($questions as $key => $q) {
            $text = $texts[$key];
            $data = (object)[
                'qtype' => $q->qtype,
                'questiontext' => $text,
                'defaultmark' => $q->defaultmark ?? 1,
                'options' => (object)['answers' => self::answers($q)],
            ];
            [$status, $issues] = $linter->lint($data);
            $items[] = [
                'name' => format_string($q->name ?? '', true, ['escape' => false]),
                'qtype' => $q->qtype,
                'status' => $status,
                'issues' => array_map(fn($i) => linter_engine::message($i), $issues),
                'duplicates' => array_map(self::visible_duplicate(...), array_slice($duplicates[$key], 0, 3)),
            ];
        }
        return $items;
    }

    /**
     * A similar question of the bank, without its name when the current user may not see the question.
     *
     * @param array $duplicate
     * @return array
     */
    protected static function visible_duplicate(array $duplicate): array {
        if (!question_has_capability_on($duplicate['questionid'], 'view')) {
            $duplicate['name'] = get_string('duplicatehidden', toolkit::COMPONENT);
        }
        return $duplicate;
    }

    /**
     * Answers of a parsed question in the shape the linter expects.
     *
     * @param \stdClass $q parsed question
     * @return array
     */
    protected static function answers(\stdClass $q): array {
        $answers = [];
        foreach ((array)($q->answer ?? []) as $i => $answer) {
            $text = is_array($answer) ? ($answer['text'] ?? '') : (string)$answer;
            $feedback = $q->feedback[$i] ?? '';
            $answers[] = (object)[
                'answer' => $text,
                'fraction' => (float)($q->fraction[$i] ?? 0),
                'feedback' => is_array($feedback) ? ($feedback['text'] ?? '') : (string)$feedback,
            ];
        }
        return $answers;
    }

    /**
     * Import through the core pipeline into a category of the bank.
     *
     * @param string $path
     * @param string $format
     * @param \stdClass $category
     * @param \context $bankcontext
     * @return int[] new question ids
     */
    public static function import(string $path, string $format, \stdClass $category, \context $bankcontext): array {
        global $COURSE;
        if ((int)$category->contextid !== (int)$bankcontext->id) {
            throw new \moodle_exception('errorcategory', toolkit::COMPONENT);
        }
        $qformat = self::format($format);
        $qformat->setCategory($category);
        $qformat->setContexts([$bankcontext]);
        $qformat->setCourse($COURSE);
        $qformat->setFilename($path);
        $qformat->setRealfilename(basename($path));
        $qformat->setMatchgrades('error');
        $qformat->setCatfromfile(false);
        $qformat->setContextfromfile(false);
        $qformat->setStoponerror(true);
        $qformat->set_display_progress(false);
        ob_start();
        $ok = $qformat->importpreprocess() && $qformat->importprocess() && $qformat->importpostprocess();
        $output = ob_get_clean();
        if (!$ok) {
            throw new \moodle_exception('errorimportfailed', toolkit::COMPONENT, '', trim(html_to_text($output, 0, false)));
        }
        $ids = array_map('intval', $qformat->questionids);
        import_completed::fire(['context' => $bankcontext, 'other' => ['count' => count($ids)]]);
        return $ids;
    }
}
