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

use qbank_academictoolkit\manager\psychometric_sync;

/**
 * Facility and discrimination spark bars, triage flag and cool-down lock.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class psychometric_column extends toolkit_column_base {
    #[\Override]
    protected function get_feature(): string {
        return 'psychometrics';
    }

    #[\Override]
    public function get_name() {
        return 'qbatpsychometrics';
    }

    #[\Override]
    public function get_title() {
        return get_string('colpsychometrics', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_default_width(): int {
        return 160;
    }

    #[\Override]
    public function is_sortable() {
        return [
            'facility' => ['field' => 'qbatp.facilityindex', 'title' => get_string('facility', 'qbank_academictoolkit')],
            'discrimination' => ['field' => 'qbatp.discriminationindex',
                'title' => get_string('discrimination', 'qbank_academictoolkit')],
        ];
    }

    #[\Override]
    protected function display_content($question, $rowclasses): void {
        echo $this->render('psychometric_cell', self::cell_context($question, $this->profile()->thresholds));
    }

    /**
     * Template context of the cell.
     *
     * @param \stdClass $question row with the qbat* fields
     * @param array $thresholds
     * @return array
     */
    public static function cell_context(\stdClass $question, array $thresholds): array {
        $attempts = (int)($question->qbatattempts ?? 0);
        $facility = $question->qbatfacility ?? null;
        $disc = $question->qbatdisc ?? null;
        $stats = (object)['attemptcount' => $attempts, 'facilityindex' => $facility, 'discriminationindex' => $disc];

        $cooldownuntil = 0;
        $last = (int)($question->qbatlastexposed ?? 0);
        if ($last && $thresholds['cooldown_days'] > 0) {
            $until = $last + $thresholds['cooldown_days'] * DAYSECS;
            $cooldownuntil = $until > time() ? $until : 0;
        }
        return [
            'hasstats' => $attempts > 0,
            'attempts' => $attempts,
            'facility' => $facility === null ? null : format_float($facility, 0),
            'facilitywidth' => $facility === null ? 0 : max(2, min(100, (int)round((float)$facility))),
            'disc' => $disc === null ? null : format_float($disc, 2),
            // Map -1..1 onto 0..100 % for the bar.
            'discwidth' => $disc === null ? 0 : max(2, min(100, (int)round(((float)$disc + 1) * 50))),
            'disclow' => $disc !== null && (float)$disc < $thresholds['min_discrimination'],
            'triage' => psychometric_sync::needs_triage($stats, $thresholds),
            'cooldown' => $cooldownuntil > 0,
            'cooldownuntil' => $cooldownuntil ? userdate($cooldownuntil, get_string('strftimedate', 'langconfig')) : '',
            'cooldowndays' => $cooldownuntil ? (int)ceil(($cooldownuntil - time()) / DAYSECS) : 0,
        ];
    }
}
