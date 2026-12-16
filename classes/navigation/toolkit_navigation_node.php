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

use core_question\local\bank\navigation_node_base;

/**
 * Question bank tertiary navigation entry for the toolkit pages
 * (overview, coverage matrix, exam assembler, smart import, settings).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toolkit_navigation_node extends navigation_node_base {
    #[\Override]
    public function get_navigation_title(): string {
        return get_string('navtitle', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_navigation_key(): string {
        return 'academictoolkit';
    }

    #[\Override]
    public function get_navigation_url(): \moodle_url {
        return new \moodle_url('/question/bank/academictoolkit/toolkit.php');
    }

    #[\Override]
    public function get_navigation_capabilities(): ?array {
        return ['qbank/academictoolkit:view'];
    }
}
