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

use core_question\local\bank\question_action_base;

/**
 * Row action that opens the inspector drawer (findings, quick fixes, review).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inspect_action extends question_action_base {
    #[\Override]
    public function get_menu_position(): int {
        return 150;
    }

    #[\Override]
    public function get_action_menu_link(\stdClass $question): ?\action_menu_link {
        $url = new \moodle_url(
            '/question/bank/academictoolkit/toolkit.php',
            ['cmid' => $this->qbank->cm->id ?? 0, 'view' => 'overview']
        );
        return new \action_menu_link_secondary(
            $url,
            new \pix_icon('i/search', ''),
            get_string('inspect', 'qbank_academictoolkit'),
            ['data-action' => 'qbat-open-inspector', 'data-questionid' => $question->id]
        );
    }
}
