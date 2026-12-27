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

namespace qbank_academictoolkit\observer;

use qbank_academictoolkit\manager\profile_manager;

/**
 * Forgets the resolved profiles when a bank may have come under the policy of another category.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_observer {
    /**
     * A course was changed. Only a move to another category matters.
     *
     * @param \core\event\course_updated $event
     */
    public static function course_updated(\core\event\course_updated $event): void {
        if (isset($event->other['updatedfields']['category'])) {
            profile_manager::purge_all();
        }
    }

    /**
     * A category was changed. The event does not tell whether it was moved.
     *
     * @param \core\event\course_category_updated $event
     */
    public static function category_updated(\core\event\course_category_updated $event): void {
        profile_manager::purge_all();
    }
}
