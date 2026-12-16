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
use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\entry_meta;

/**
 * Set the learning outcome and/or Bloom level of one question from the inspector.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_classification extends external_api {
    /**
     * Parameters. Both values default to null, which leaves them unchanged.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionid' => new external_value(PARAM_INT, 'Question id'),
            'outcomecode' => new external_value(
                PARAM_TEXT,
                'Outcome code, empty to clear, null to keep',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
            'bloomlevel' => new external_value(
                PARAM_INT,
                'Bloom level 1 to 6, 0 to clear, null to keep',
                VALUE_DEFAULT,
                null,
                NULL_ALLOWED
            ),
        ]);
    }

    /**
     * Store the classification and return the refreshed report.
     *
     * @param int $questionid
     * @param string|null $outcomecode
     * @param int|null $bloomlevel
     * @return array report
     */
    public static function execute(int $questionid, ?string $outcomecode = null, ?int $bloomlevel = null): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['questionid' => $questionid, 'outcomecode' => $outcomecode, 'bloomlevel' => $bloomlevel]
        );
        [$data, $context] = question_helper::load($params['questionid']);
        self::validate_context($context);
        question_helper::require_view($data, $context);
        question_require_capability_on($data, 'edit');
        coverage_manager::assign(
            $context,
            [(int)$data->questionbankentryid],
            $params['outcomecode'],
            $params['bloomlevel'] === null ? null : (int)$params['bloomlevel']
        );
        return question_helper::report($data, $context, entry_meta::get((int)$data->questionbankentryid));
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
