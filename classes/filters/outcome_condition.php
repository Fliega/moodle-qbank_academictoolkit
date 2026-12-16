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

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Filter by learning outcome code (or untagged).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outcome_condition extends toolkit_condition_base {
    /** @var string Value that selects entries without an outcome. */
    public const NONE = '-';

    #[\Override]
    public static function get_condition_key() {
        return 'qbatoutcome';
    }

    #[\Override]
    public function get_title() {
        return get_string('filteroutcome', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_initial_values() {
        global $DB;
        $values = [['value' => self::NONE, 'title' => get_string('outcomenone', 'qbank_academictoolkit')]];
        if (empty($this->qbank)) {
            return $values;
        }
        $context = $this->qbank->get_most_specific_context();
        $codes = array_keys(profile_manager::get_profile($context)->outcomes);
        $used = $DB->get_fieldset_sql("SELECT DISTINCT m.outcomecode
                                         FROM {qbank_academictoolkit_entry_meta} m
                                         JOIN {question_bank_entries} qbe ON qbe.id = m.questionbankentryid
                                         JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                        WHERE qc.contextid = ? AND m.outcomecode IS NOT NULL", [$context->id]);
        $codes = array_unique(array_merge($codes, $used));
        sort($codes, SORT_NATURAL);
        foreach ($codes as $code) {
            $values[] = ['value' => $code, 'title' => $code];
        }
        return $values;
    }

    #[\Override]
    public static function build_query_from_filter(array $filter): array {
        global $DB;
        $fragments = [];
        $codes = [];
        foreach (self::values($filter) as $value) {
            if ($value === self::NONE) {
                $fragments[] = ["qbe.id NOT IN (SELECT qbatou.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatou
                                                 WHERE qbatou.outcomecode IS NOT NULL)", []];
            } else if (($code = toolkit::clean_outcome_code((string)$value)) !== '') {
                $codes[] = $code;
            }
        }
        if ($codes) {
            [$insql, $params] = $DB->get_in_or_equal($codes, SQL_PARAMS_NAMED, 'qbatoc');
            $fragments[] = ["qbe.id IN (SELECT qbatom.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatom
                                         WHERE qbatom.outcomecode $insql)", $params];
        }
        return self::combine($filter, $fragments);
    }
}
