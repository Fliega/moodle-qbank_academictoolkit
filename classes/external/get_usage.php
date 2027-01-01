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

namespace qbank_academictoolkit\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\usage_radar;

/**
 * Quizzes that use a question, with exam window and open attempts.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_usage extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionid' => new external_value(PARAM_INT, 'Question id (any version of the entry)'),
        ]);
    }

    /**
     * List the usage.
     *
     * @param int $questionid
     * @return array
     */
    public static function execute(int $questionid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['questionid' => $questionid]);
        [$data, $context] = question_helper::load($params['questionid']);
        self::validate_context($context);
        question_helper::require_view($data, $context);
        $details = usage_radar::details((int)$data->questionbankentryid);
        $format = get_string('strftimedatetimeshort', 'langconfig');
        foreach ($details['quizzes'] as &$quiz) {
            $quiz['window'] = ($quiz['timeopen'] ? userdate($quiz['timeopen'], $format) : '–') . ' – ' .
                ($quiz['timeclose'] ? userdate($quiz['timeclose'], $format) : '–');
            unset($quiz['timeopen'], $quiz['timeclose']);
        }
        return $details + ['hiddenlabel' => toolkit::count_string('usagehidden', $details['hidden'])];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'quizzes' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Quiz course module id'),
                'name' => new external_value(PARAM_RAW, 'Quiz name, plain text'),
                'course' => new external_value(PARAM_RAW, 'Course short name, plain text'),
                'window' => new external_value(PARAM_TEXT, 'Exam window'),
                'live' => new external_value(PARAM_INT, 'Open student attempts'),
                'url' => new external_value(PARAM_URL, 'Quiz URL'),
            ])),
            'hidden' => new external_value(PARAM_INT, 'Quizzes the user cannot see'),
            'hiddenlabel' => new external_value(PARAM_TEXT, 'Formatted number of these quizzes'),
        ]);
    }
}
