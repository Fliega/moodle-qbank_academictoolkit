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
 * Legacy callbacks that have no hook equivalent yet.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the department readiness dashboard to course category navigation.
 *
 * @param navigation_node $navigation
 * @param context_coursecat $context
 */
function qbank_academictoolkit_extend_navigation_category_settings(navigation_node $navigation, context_coursecat $context): void {
    \qbank_academictoolkit\navigation\category_rollup_nav::extend($navigation, $context);
}

/**
 * User preferences this plugin lets the user change through core_user_set_user_preferences.
 *
 * @return array
 */
function qbank_academictoolkit_user_preferences(): array {
    return [
        'qbank_academictoolkit_expandall' => [
            'type' => PARAM_BOOL,
            'null' => NULL_NOT_ALLOWED,
            'default' => false,
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
    ];
}
