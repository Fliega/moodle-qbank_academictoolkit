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

namespace qbank_academictoolkit\columns;

use qbank_academictoolkit\local\toolkit;

/**
 * Learning outcome and Bloom level chips.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outcome_badge_column extends toolkit_column_base {
    #[\Override]
    protected function get_feature(): string {
        return 'outcomes';
    }

    #[\Override]
    public function get_name() {
        return 'qbatoutcomes';
    }

    #[\Override]
    public function get_title() {
        return get_string('coloutcomes', 'qbank_academictoolkit');
    }

    #[\Override]
    public function is_sortable() {
        return [
            'outcome' => ['field' => 'qbatm.outcomecode', 'title' => get_string('outcome', 'qbank_academictoolkit')],
            'bloom' => ['field' => 'qbatm.bloomlevel', 'title' => get_string('bloomlevel', 'qbank_academictoolkit')],
        ];
    }

    #[\Override]
    protected function display_content($question, $rowclasses): void {
        $code = $question->qbatoutcome ?? null;
        $bloom = isset($question->qbatbloom) ? (int)$question->qbatbloom : 0;
        $profile = $this->profile();
        echo $this->render('outcome_chips', [
            'code' => $code,
            'description' => $code ? ($profile->outcomes[$code] ?? '') : '',
            'bloom' => $bloom ? toolkit::bloom_name($bloom) : '',
            'bloomlevel' => $bloom,
            'empty' => !$code && !$bloom,
            'variant' => !empty($question->qbatvariantparent),
        ]);
    }
}
