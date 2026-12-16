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
use qbank_academictoolkit\manager\profile_manager;

/**
 * Row action that opens the Variant Studio for a question.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clone_variants_action extends question_action_base {
    #[\Override]
    public function get_menu_position(): int {
        return 260;
    }

    #[\Override]
    public function get_action_menu_link(\stdClass $question): ?\action_menu_link {
        $context = $this->qbank->get_most_specific_context();
        if (
            !has_capability('qbank/academictoolkit:manageblueprints', $context)
                || !has_capability('moodle/question:add', $context)
                || in_array($question->qtype, ['random', 'description'], true)
        ) {
            return null;
        }
        $active = profile_manager::feature_enabled($context, 'variants');
        $url = new \moodle_url(
            '/question/bank/academictoolkit/variants.php',
            ['cmid' => $this->qbank->cm->id ?? 0, 'id' => $question->id]
        );
        return new \action_menu_link_secondary(
            $url,
            new \pix_icon('e/table', ''),
            get_string('generatevariants', 'qbank_academictoolkit'),
            ['class' => 'qbat-feature-variants' . ($active ? '' : ' d-none')]
        );
    }
}
