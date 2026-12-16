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

use core_question\local\bank\question_version_status;

/**
 * Review queue: draft questions assigned to me, unassigned drafts or every draft.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_queue_condition extends toolkit_condition_base {
    #[\Override]
    public static function get_condition_key() {
        return 'qbatreview';
    }

    #[\Override]
    public function get_title() {
        return get_string('filterreview', 'qbank_academictoolkit');
    }

    #[\Override]
    public function allow_multiple() {
        return false;
    }

    #[\Override]
    public function get_initial_values() {
        $values = [];
        foreach (['mine', 'unassigned', 'all'] as $value) {
            $values[] = ['value' => $value, 'title' => get_string('reviewqueue' . $value, 'qbank_academictoolkit')];
        }
        return $values;
    }

    #[\Override]
    public static function build_query_from_filter(array $filter): array {
        global $USER;
        $values = self::values($filter);
        if (!$values) {
            return ['', []];
        }
        $draft = 'qv.status = :qbatdraft';
        $params = ['qbatdraft' => question_version_status::QUESTION_STATUS_DRAFT];
        switch ($values[0]) {
            case 'mine':
                $sql = "$draft AND qbe.id IN (SELECT qbatrm.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatrm
                                              WHERE qbatrm.revieweruserid = :qbatme)";
                $params['qbatme'] = (int)$USER->id;
                break;
            case 'unassigned':
                $sql = "$draft AND qbe.id NOT IN (SELECT qbatru.questionbankentryid FROM {qbank_academictoolkit_entry_meta} qbatru
                                                  WHERE qbatru.revieweruserid IS NOT NULL)";
                break;
            default:
                $sql = $draft;
        }
        return self::combine($filter, [[$sql, $params]]);
    }
}
