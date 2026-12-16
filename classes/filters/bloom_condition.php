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
 * Filter by Bloom level.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bloom_condition extends toolkit_condition_base {
    #[\Override]
    public static function get_condition_key() {
        return 'qbatbloom';
    }

    #[\Override]
    public function get_title() {
        return get_string('filterbloom', 'qbank_academictoolkit');
    }

    #[\Override]
    public function get_initial_values() {
        $values = [];
        foreach (toolkit::BLOOM_LEVELS as $level) {
            $values[] = ['value' => $level, 'title' => toolkit::bloom_name($level)];
        }
        return $values;
    }

    #[\Override]
    public static function build_query_from_filter(array $filter): array {
        global $DB;
        $levels = array_values(array_intersect(array_map('intval', self::values($filter)), toolkit::BLOOM_LEVELS));
        if (!$levels) {
            return ['', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($levels, SQL_PARAMS_NAMED, 'qbatbl');
        return self::combine($filter, [["qbe.id IN (SELECT qbatbm.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatbm
                                                    WHERE qbatbm.bloomlevel $insql)", $params]]);
    }
}
