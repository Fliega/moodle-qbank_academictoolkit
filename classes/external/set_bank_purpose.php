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
use qbank_academictoolkit\manager\profile_manager;

/**
 * Change the purpose of a question bank.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_bank_purpose extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Module context id of the bank'),
            'purpose' => new external_value(PARAM_ALPHAEXT, 'New purpose'),
        ]);
    }

    /**
     * Change the purpose.
     *
     * @param int $contextid
     * @param string $purpose
     * @return array
     */
    public static function execute(int $contextid, string $purpose): array {
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'purpose' => $purpose]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        if (!$context instanceof \context_module) {
            throw new \moodle_exception('errornotbank', 'qbank_academictoolkit');
        }
        require_capability('qbank/academictoolkit:configurebank', $context);
        $profile = profile_manager::set_purpose($context, $params['purpose']);
        return [
            'purpose' => $profile->purpose,
            'features' => $profile->features,
            'locked' => $profile->locked,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'purpose' => new external_value(PARAM_ALPHAEXT, 'Purpose now in effect'),
            'features' => new external_multiple_structure(new external_value(PARAM_ALPHA, 'Feature key')),
            'locked' => new external_value(PARAM_BOOL, 'Whether the profile is locked'),
        ]);
    }
}
