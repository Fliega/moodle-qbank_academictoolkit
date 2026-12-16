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

use core\output\datafilter;
use core_question\local\bank\condition;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Shared helpers for the toolkit filter conditions.
 *
 * Conditions filter on qbe.id through subqueries on the plugin tables, so they work in the
 * bank view and in any other place core builds question queries from filters.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class toolkit_condition_base extends condition {
    #[\Override]
    public function allow_custom() {
        return false;
    }

    #[\Override]
    public function get_join_list(): array {
        return [datafilter::JOINTYPE_ANY, datafilter::JOINTYPE_NONE];
    }

    /**
     * Combine one SQL fragment per selected value according to the join type.
     *
     * @param array $filter
     * @param array $fragments list of [sql, params]
     * @return array [where, params]
     */
    protected static function combine(array $filter, array $fragments): array {
        if (!$fragments) {
            return ['', []];
        }
        $where = [];
        $params = [];
        foreach ($fragments as [$sql, $p]) {
            $where[] = '(' . $sql . ')';
            $params += $p;
        }
        $sql = '(' . implode(' OR ', $where) . ')';
        if ((int)($filter['jointype'] ?? self::JOINTYPE_DEFAULT) === datafilter::JOINTYPE_NONE) {
            $sql = 'NOT ' . $sql;
        }
        return [$sql, $params];
    }

    /**
     * Thresholds of the bank on the current page, site defaults elsewhere.
     *
     * Filters build their SQL statically, without the view; the page context is the
     * bank module context on question bank pages.
     *
     * @return array
     */
    protected static function page_thresholds(): array {
        global $PAGE;
        try {
            $context = $PAGE->context;
        } catch (\Throwable $e) {
            $context = null;
        }
        if ($context instanceof \context_module) {
            return profile_manager::get_profile($context)->thresholds;
        }
        return profile_manager::site_defaults();
    }

    /**
     * Selected values of a filter, without empty strings.
     *
     * @param array $filter
     * @return array
     */
    protected static function values(array $filter): array {
        return array_values(array_filter((array)($filter['values'] ?? []), fn($v) => $v !== '' && $v !== null));
    }
}
