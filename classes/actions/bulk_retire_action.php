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
 * Bulk action: move to the revision pool and set to draft.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_retire_action extends \core_question\local\bank\bulk_action_base {
    #[\Override]
    public function get_bulk_action_title(): string {
        return get_string('bulkretire', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_key(): string {
        return 'qbatretire';
    }

    #[\Override]
    public function get_bulk_action_url(): \moodle_url {
        return new \moodle_url('/question/bank/academictoolkit/bulk.php', ['action' => 'retire']);
    }

    #[\Override]
    public function get_bulk_action_capabilities(): ?array {
        return ['moodle/question:moveall'];
    }
}
