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

/**
 * External function definitions for the Academic Toolkit (AJAX only, session based).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qbank_academictoolkit_set_bank_purpose' => [
        'classname' => '\qbank_academictoolkit\external\set_bank_purpose',
        'description' => 'Change the purpose profile of a question bank.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:configurebank',
    ],
    'qbank_academictoolkit_get_xray' => [
        'classname' => '\qbank_academictoolkit\external\get_xray',
        'description' => 'Return the inline preview data of a question: text, answers, feedback and selection rates.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:view',
    ],
    'qbank_academictoolkit_get_lint_report' => [
        'classname' => '\qbank_academictoolkit\external\get_lint_report',
        'description' => 'Run the pre-flight linter on a question and return its findings.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:view',
    ],
    'qbank_academictoolkit_quickfix_alt_text' => [
        'classname' => '\qbank_academictoolkit\external\quickfix_alt_text',
        'description' => 'Add alternative text to an image in the question text and lint again.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'moodle/question:editmine, moodle/question:editall',
    ],
    'qbank_academictoolkit_review_item' => [
        'classname' => '\qbank_academictoolkit\external\review_item',
        'description' => 'Approve a draft question (status ready) or return it to the author with a comment.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:approveitems',
    ],
    'qbank_academictoolkit_set_classification' => [
        'classname' => '\qbank_academictoolkit\external\set_classification',
        'description' => 'Set the learning outcome and Bloom level of one question and mirror them as tags.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:view',
    ],
    'qbank_academictoolkit_get_usage' => [
        'classname' => '\qbank_academictoolkit\external\get_usage',
        'description' => 'List the quizzes that use a question, with open attempt counts.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:view',
    ],
    'qbank_academictoolkit_get_pool_depth' => [
        'classname' => '\qbank_academictoolkit\external\get_pool_depth',
        'description' => 'Count the eligible questions for each rule of an exam blueprint.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qbank/academictoolkit:manageblueprints',
    ],
];
