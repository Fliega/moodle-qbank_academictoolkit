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
use qbank_academictoolkit\manager\blueprint_assembler;

/**
 * Pool depth of every rule of a blueprint draft.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_pool_depth extends external_api {
    /** @var int Maximum size of the rules JSON. */
    protected const MAX_RULES_LENGTH = 65536;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Bank module context id'),
            'rules' => new external_value(PARAM_RAW, 'Rules as JSON array'),
            'quizcmid' => new external_value(PARAM_INT, 'Target quiz to exclude its questions, 0 for none', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Count eligible questions.
     *
     * @param int $contextid
     * @param string $rules
     * @param int $quizcmid
     * @return array
     */
    public static function execute(int $contextid, string $rules, int $quizcmid = 0): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'rules' => $rules, 'quizcmid' => $quizcmid]
        );
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        require_capability('qbank/academictoolkit:manageblueprints', $context);
        if (strlen($params['rules']) > self::MAX_RULES_LENGTH) {
            throw new \invalid_parameter_exception('Rules too long');
        }
        $decoded = json_decode($params['rules'], true);
        if (!is_array($decoded)) {
            throw new \invalid_parameter_exception('Rules must be a JSON array');
        }
        [$clean, $errors] = blueprint_assembler::clean_rules($decoded, $context);
        $quizid = 0;
        if ($params['quizcmid']) {
            $cm = get_coursemodule_from_id('quiz', $params['quizcmid'], 0, false, MUST_EXIST);
            // Only the quiz id is used, to exclude questions already in it; no content of the quiz is returned.
            if (has_capability('mod/quiz:manage', \context_module::instance($cm->id))) {
                $quizid = (int)$cm->instance;
            }
        }
        return [
            'rules' => blueprint_assembler::pool_depth($clean, $context, $quizid),
            'errors' => array_map(fn($e) => ['rule' => (int)$e['rule'], 'field' => (string)$e['field'],
                'message' => $e['message']], $errors),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'rules' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Rule index'),
                'requested' => new external_value(PARAM_INT, 'Questions requested'),
                'eligible' => new external_value(PARAM_INT, 'Questions eligible'),
                'state' => new external_value(PARAM_ALPHA, 'healthy, tight or short'),
                'relaxdays' => new external_value(PARAM_INT, 'Cool-down days that would fill the rule, -1 for no suggestion'),
                'relaxeligible' => new external_value(PARAM_INT, 'Eligible questions with that cool-down'),
            ])),
            'errors' => new external_multiple_structure(new external_single_structure([
                'rule' => new external_value(PARAM_INT, 'Rule index, -1 for the blueprint'),
                'field' => new external_value(PARAM_ALPHAEXT, 'Field name'),
                'message' => new external_value(PARAM_TEXT, 'Message'),
            ])),
        ]);
    }
}
