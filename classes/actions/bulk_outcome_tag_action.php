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

namespace qbank_academictoolkit\actions;

/**
 * Bulk action: assign a learning outcome and Bloom level, mirrored as core tags.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_outcome_tag_action extends \core_question\local\bank\bulk_action_base {
    #[\Override]
    public function get_bulk_action_title(): string {
        return get_string('bulkoutcomes', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_key(): string {
        return 'qbatoutcomes';
    }

    #[\Override]
    public function get_bulk_action_url(): \moodle_url {
        return new \moodle_url('/question/bank/academictoolkit/bulk.php', ['action' => 'outcomes']);
    }

    #[\Override]
    public function get_bulk_action_capabilities(): ?array {
        return ['moodle/question:editall', 'moodle/question:editmine'];
    }
}
