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

namespace qbank_academictoolkit\filters;

/**
 * Filter by exposure state: in cool-down, never used, over-exposed or in need of triage.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exposure_condition extends toolkit_condition_base {
    #[\Override]
    public static function get_condition_key() {
        return 'qbatexposure';
    }

    #[\Override]
    public function get_title() {
        return get_string('filterexposure', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_initial_values() {
        $values = [];
        foreach (['cooldown', 'never', 'overexposed', 'triage'] as $value) {
            $values[] = ['value' => $value, 'title' => get_string('exposure' . $value, 'qbank_academictoolkit')];
        }
        return $values;
    }

    #[\Override]
    public static function build_query_from_filter(array $filter): array {
        $thresholds = self::page_thresholds();
        $fragments = [];
        foreach (array_unique(self::values($filter)) as $value) {
            switch ($value) {
                case 'cooldown':
                    $fragments[] = ["qbe.id IN (SELECT qbatec.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatec
                                                 WHERE qbatec.lastexposedtime > :qbatcooldowncut)",
                        ['qbatcooldowncut' => time() - $thresholds['cooldown_days'] * DAYSECS]];
                    break;
                case 'never':
                    $fragments[] = ["qbe.id NOT IN (SELECT qbaten.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbaten
                                                     WHERE qbaten.exposurecount > 0)
                                     AND qbe.id NOT IN (SELECT qbatqr.questionbankentryid FROM {question_references} qbatqr
                                                         WHERE qbatqr.component = :qbatnevercomp)",
                        ['qbatnevercomp' => 'mod_quiz']];
                    break;
                case 'overexposed':
                    $fragments[] = ["qbe.id IN (SELECT qbateo.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbateo
                                                 WHERE qbateo.exposurecount > :qbatmaxexp)",
                        ['qbatmaxexp' => $thresholds['max_exposure']]];
                    break;
                case 'triage':
                    $fragments[] = ["qbe.id IN (SELECT qbatpt.questionbankentryid FROM {qbank_academictoolkit_psychometrics} qbatpt
                                                 WHERE qbatpt.attemptcount > 0
                                                   AND (qbatpt.discriminationindex < :qbatmindisc
                                                        OR qbatpt.facilityindex < :qbatflow OR qbatpt.facilityindex > :qbatfhigh))",
                        ['qbatmindisc' => $thresholds['min_discrimination'], 'qbatflow' => $thresholds['facility_low'],
                            'qbatfhigh' => $thresholds['facility_high']]];
                    break;
            }
        }
        return self::combine($filter, $fragments);
    }
}
