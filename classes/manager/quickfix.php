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

use qbank_academictoolkit\event\lint_quickfix_applied;
use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * One-step fixes offered by the inspector drawer.
 *
 * A fix rewrites the latest version in place only while no student attempt uses it;
 * once attempted, a change must go through the question editor so a new version keeps
 * past attempts intact.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quickfix {
    /**
     * Set the alternative text of an image in the question text.
     *
     * @param int $questionid
     * @param int $index zero-based image index
     * @param string $alttext
     * @return \stdClass new entry metadata after linting
     */
    public static function alt_text(int $questionid, int $index, string $alttext): \stdClass {
        global $DB;
        $alttext = trim(clean_param($alttext, PARAM_TEXT));
        if ($alttext === '' || \core_text::strlen($alttext) > 250) {
            throw new \moodle_exception('erroralttext', toolkit::COMPONENT);
        }
        $question = $DB->get_record('question', ['id' => $questionid], 'id, questiontext', MUST_EXIST);
        $version = $DB->get_record('question_versions', ['questionid' => $questionid], '*', MUST_EXIST);
        $latest = $DB->get_field('question_versions', 'MAX(version)', ['questionbankentryid' => $version->questionbankentryid]);
        if ((int)$latest !== (int)$version->version) {
            throw new \moodle_exception('errornotlatest', toolkit::COMPONENT);
        }
        if ($DB->record_exists('question_attempts', ['questionid' => $questionid])) {
            throw new \moodle_exception('errorquestionattempted', toolkit::COMPONENT);
        }
        $html = linter_engine::set_image_alt((string)$question->questiontext, $index, $alttext);
        $DB->update_record('question', (object)['id' => $questionid, 'questiontext' => $html, 'timemodified' => time(),
            'modifiedby' => toolkit::actor() ?: null]);
        \question_bank::notify_question_edited($questionid);
        $meta = linter_engine::lint_and_store($questionid);

        $data = \question_bank::load_question_data($questionid);
        lint_quickfix_applied::fire([
            'context' => \context::instance_by_id((int)$data->contextid),
            'objectid' => $questionid,
            'other' => ['fix' => 'alttext'],
        ]);
        return $meta;
    }
}
