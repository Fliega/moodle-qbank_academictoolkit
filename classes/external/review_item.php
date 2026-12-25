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
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\review_manager;

/**
 * Approve a draft or return it to its author.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_item extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionid' => new external_value(PARAM_INT, 'Question id'),
            'decision' => new external_value(PARAM_ALPHA, 'approve or return'),
            'comment' => new external_value(PARAM_RAW, 'Comment as plain text, required when returning', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Record the decision.
     *
     * @param int $questionid
     * @param string $decision
     * @param string $comment
     * @return array report after the change
     */
    public static function execute(int $questionid, string $decision, string $comment = ''): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['questionid' => $questionid, 'decision' => $decision, 'comment' => $comment]
        );
        [$data, $context] = question_helper::load($params['questionid']);
        self::validate_context($context);
        question_helper::require_view($data, $context);
        require_capability('qbank/academictoolkit:approveitems', $context);

        if ($params['decision'] === 'approve') {
            $data = review_manager::approve($params['questionid'], $params['comment']);
        } else if ($params['decision'] === 'return') {
            $data = review_manager::return_to_author($params['questionid'], $params['comment']);
        } else {
            throw new \invalid_parameter_exception('Unknown decision');
        }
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
