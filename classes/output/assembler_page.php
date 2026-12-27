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

namespace qbank_academictoolkit\output;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\blueprint_assembler;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Template data of the exam assembler page.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assembler_page {
    /**
     * Build the template context.
     *
     * @param \context $context bank context
     * @param int $cmid
     * @param \moodle_url $url page URL
     * @param array|null $draft name, blueprintid, quizcmid and rules that the server has refused
     * @return array
     */
    public static function export(\context $context, int $cmid, \moodle_url $url, ?array $draft = null): array {
        global $DB, $PAGE, $COURSE;
        $profile = profile_manager::get_profile($context);

        $blueprints = [];
        foreach (blueprint_assembler::get_blueprints($context) as $bp) {
            $blueprints[] = [
                'id' => (int)$bp->id,
                'name' => format_string($bp->name, true, ['escape' => false]),
                'rulecount' => count($bp->rules),
                'questioncount' => array_sum(array_column($bp->rules, 'count')),
                'rulesjson' => json_encode($bp->rules),
                'modified' => userdate((int)$bp->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            ];
        }

        // Quizzes of this course the user can edit and that have no attempts yet.
        $quizzes = [];
        foreach (get_fast_modinfo($COURSE)->get_instances_of('quiz') as $cm) {
            if (!$cm->uservisible || !has_capability('mod/quiz:manage', $cm->context)) {
                continue;
            }
            $hasattempts = $DB->record_exists('quiz_attempts', ['quiz' => $cm->instance, 'preview' => 0]);
            $quizzes[] = [
                'cmid' => (int)$cm->id,
                'name' => $cm->get_formatted_name(['escape' => false]),
                'disabled' => $hasattempts,
            ];
        }

        $categories = [];
        foreach (
            $DB->get_records_select(
                'question_categories',
                'contextid = ? AND parent <> 0',
                [$context->id],
                'parent, sortorder, name',
                'id, name'
            ) as $category
        ) {
            $categories[] = ['id' => (int)$category->id, 'name' => format_string($category->name, true, ['escape' => false])];
        }
        $outcomes = array_keys($profile->outcomes);

        $config = [
            'contextid' => (int)$context->id,
            'cooldown' => (int)$profile->thresholds['cooldown_days'],
            'categories' => $categories,
            'outcomes' => $outcomes,
            'blooms' => array_map(fn($l) => ['level' => $l, 'name' => toolkit::bloom_name($l)], toolkit::BLOOM_LEVELS),
            'draft' => $draft,
        ];
        $PAGE->requires->js_call_amd('qbank_academictoolkit/blueprint_builder', 'init', ['#qbat-assembler']);

        return [
            'cmid' => $cmid,
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'blueprints' => $blueprints,
            'hasblueprints' => !empty($blueprints),
            'quizzes' => $quizzes,
            'hasquizzes' => !empty($quizzes),
            'config' => json_encode($config),
            'createquizurl' => (new \moodle_url('/course/modedit.php', ['add' => 'quiz', 'course' => $COURSE->id,
                'section' => 0, 'return' => 0]))->out(false),
        ];
    }
}
