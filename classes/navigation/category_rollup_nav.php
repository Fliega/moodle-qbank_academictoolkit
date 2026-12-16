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

namespace qbank_academictoolkit\navigation;

use qbank_academictoolkit\local\toolkit;

/**
 * Adds the department readiness dashboard to course category navigation.
 *
 * Core offers no hook for category settings navigation yet, so lib.php forwards the
 * legacy callback here.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_rollup_nav {
    /**
     * Extend the category settings navigation.
     *
     * @param \navigation_node $navigation
     * @param \context_coursecat $context
     */
    public static function extend(\navigation_node $navigation, \context_coursecat $context): void {
        if (!toolkit::is_enabled() || !has_capability('qbank/academictoolkit:viewdepartmentrollup', $context)) {
            return;
        }
        $navigation->add(
            get_string('rollup', 'qbank_academictoolkit'),
            new \moodle_url('/question/bank/academictoolkit/rollup.php', ['categoryid' => $context->instanceid]),
            \navigation_node::TYPE_SETTING,
            null,
            'qbank_academictoolkit_rollup',
            new \pix_icon('i/report', '')
        );
    }
}
