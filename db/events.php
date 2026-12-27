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
 * Event observers for the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\question_created',
        'callback' => '\qbank_academictoolkit\observer\question_observer::question_saved',
    ],
    [
        'eventname' => '\core\event\question_updated',
        'callback' => '\qbank_academictoolkit\observer\question_observer::question_saved',
    ],
    [
        'eventname' => '\core\event\question_deleted',
        'callback' => '\qbank_academictoolkit\observer\question_observer::question_deleted',
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\qbank_academictoolkit\observer\question_observer::module_deleted',
    ],
    [
        'eventname' => '\core\event\course_updated',
        'callback' => '\qbank_academictoolkit\observer\category_observer::course_updated',
    ],
    [
        'eventname' => '\core\event\course_category_updated',
        'callback' => '\qbank_academictoolkit\observer\category_observer::category_updated',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\qbank_academictoolkit\observer\quiz_observer::attempt_submitted',
    ],
    [
        'eventname' => '\mod_quiz\event\slot_created',
        'callback' => '\qbank_academictoolkit\observer\quiz_observer::slots_changed',
    ],
    [
        'eventname' => '\mod_quiz\event\slot_deleted',
        'callback' => '\qbank_academictoolkit\observer\quiz_observer::slots_changed',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_started',
        'callback' => '\qbank_academictoolkit\observer\quiz_observer::slots_changed',
    ],
];
