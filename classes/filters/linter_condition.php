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

/**
 * Filter by pre-flight lint result.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class linter_condition extends toolkit_condition_base {
    #[\Override]
    public static function get_condition_key() {
        return 'qbatlint';
    }

    #[\Override]
    public function get_title() {
        return get_string('filterlint', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_initial_values() {
        return [
            ['value' => toolkit::LINT_PASS, 'title' => get_string('lintpass', 'qbank_academictoolkit')],
            ['value' => toolkit::LINT_WARNING, 'title' => get_string('lintwarning', 'qbank_academictoolkit')],
            ['value' => toolkit::LINT_ERROR, 'title' => get_string('linterror', 'qbank_academictoolkit')],
            ['value' => toolkit::LINT_UNCHECKED, 'title' => get_string('lintunchecked', 'qbank_academictoolkit')],
        ];
    }

    #[\Override]
    public static function build_query_from_filter(array $filter): array {
        global $DB;
        $values = array_values(array_intersect(
            array_map('intval', self::values($filter)),
            [toolkit::LINT_UNCHECKED, toolkit::LINT_PASS, toolkit::LINT_WARNING, toolkit::LINT_ERROR]
        ));
        if (!$values) {
            return ['', []];
        }
        $fragments = [];
        $checked = array_values(array_diff($values, [toolkit::LINT_UNCHECKED]));
        if ($checked) {
            [$insql, $params] = $DB->get_in_or_equal($checked, SQL_PARAMS_NAMED, 'qbatlint');
            $fragments[] = ["qbe.id IN (SELECT qbatlm.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatlm
                                         WHERE qbatlm.lintstatus $insql)", $params];
        }
        if (in_array(toolkit::LINT_UNCHECKED, $values, true)) {
            $fragments[] = ["qbe.id NOT IN (SELECT qbatlu.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatlu
                                             WHERE qbatlu.lintstatus > 0)", []];
        }
        return self::combine($filter, $fragments);
    }
}
