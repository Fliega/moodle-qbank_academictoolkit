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
use core_external\external_single_structure;
use core_external\external_value;
use qbank_academictoolkit\manager\quickfix;

/**
 * Set the alternative text of an image in a question and return the new report.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quickfix_alt_text extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionid' => new external_value(PARAM_INT, 'Question id'),
            'index' => new external_value(PARAM_INT, 'Zero-based index of the image in the question text'),
            'alttext' => new external_value(PARAM_RAW, 'Alternative text, plain text'),
        ]);
    }

    /**
     * Apply the fix.
     *
     * @param int $questionid
     * @param int $index
     * @param string $alttext
     * @return array report
     */
    public static function execute(int $questionid, int $index, string $alttext): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['questionid' => $questionid, 'index' => $index, 'alttext' => $alttext]
        );
        [$data, $context] = question_helper::load($params['questionid']);
        self::validate_context($context);
        question_helper::require_view($data, $context);
        question_require_capability_on($data, 'edit');
        $meta = quickfix::alt_text($params['questionid'], $params['index'], $params['alttext']);
        [$data] = question_helper::load($params['questionid']);
        return question_helper::report($data, $context, $meta);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return question_helper::report_returns();
    }
}
