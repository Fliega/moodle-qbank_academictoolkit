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

namespace qbank_academictoolkit\manager;

/**
 * Read and write the version-independent metadata of question bank entries.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class entry_meta {
    /**
     * Metadata of one entry, or a default record when none is stored yet.
     *
     * @param int $entryid question_bank_entries.id
     * @return \stdClass
     */
    public static function get(int $entryid): \stdClass {
        global $DB;
        $record = $DB->get_record('qbank_academictoolkit_entry_meta', ['questionbankentryid' => $entryid]);
        return $record ? self::cast($record) : self::blank($entryid);
    }

    /**
     * Metadata for many entries in one query.
     *
     * @param int[] $entryids
     * @return \stdClass[] keyed by entry id; missing entries get a default record
     */
    public static function get_many(array $entryids): array {
        global $DB;
        $entryids = array_values(array_unique(array_map('intval', $entryids)));
        $result = [];
        if (!$entryids) {
            return $result;
        }
        foreach (array_chunk($entryids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $records = $DB->get_records_select('qbank_academictoolkit_entry_meta', "questionbankentryid $insql", $params);
            foreach ($records as $record) {
                $result[(int)$record->questionbankentryid] = self::cast($record);
            }
        }
        foreach ($entryids as $id) {
            $result[$id] ??= self::blank($id);
        }
        return $result;
    }

    /**
     * Insert or update fields of an entry's metadata.
     *
     * @param int $entryid
     * @param array $fields
     * @return \stdClass stored record
     */
    public static function update(int $entryid, array $fields): \stdClass {
        global $DB;
        $existing = $DB->get_record('qbank_academictoolkit_entry_meta', ['questionbankentryid' => $entryid]);
        $fields['timemodified'] = time();
        if ($existing) {
            $record = (object)(['id' => $existing->id] + $fields);
            $DB->update_record('qbank_academictoolkit_entry_meta', $record);
        } else {
            $record = (object)($fields + (array)self::blank($entryid));
            unset($record->id);
            try {
                $record->id = $DB->insert_record('qbank_academictoolkit_entry_meta', $record);
            } catch (\dml_write_exception $e) {
                // Another request created the row in between (unique key); update that one instead.
                $existing = $DB->get_record(
                    'qbank_academictoolkit_entry_meta',
                    ['questionbankentryid' => $entryid],
                    '*',
                    MUST_EXIST
                );
                $DB->update_record('qbank_academictoolkit_entry_meta', (object)(['id' => $existing->id] + $fields));
            }
        }
        return self::get($entryid);
    }

    /**
     * Default metadata.
     *
     * @param int $entryid
     * @return \stdClass
     */
    protected static function blank(int $entryid): \stdClass {
        return (object)[
            'id' => 0,
            'questionbankentryid' => $entryid,
            'outcomecode' => null,
            'bloomlevel' => null,
            'variantparentid' => null,
            'revieweruserid' => null,
            'lintstatus' => 0,
            'lintissuesjson' => null,
            'lintversion' => 0,
            'texthash' => null,
            'lastexposedtime' => 0,
            'exposurecount' => 0,
            'timemodified' => 0,
        ];
    }

    /**
     * Cast the numeric fields of a stored record.
     *
     * @param \stdClass $record
     * @return \stdClass
     */
    protected static function cast(\stdClass $record): \stdClass {
        foreach (
            ['id', 'questionbankentryid', 'lintstatus', 'lintversion', 'lastexposedtime', 'exposurecount',
                'timemodified'] as $field
        ) {
            $record->$field = (int)$record->$field;
        }
        foreach (['bloomlevel', 'variantparentid', 'revieweruserid'] as $field) {
            $record->$field = $record->$field === null ? null : (int)$record->$field;
        }
        return $record;
    }

    /**
     * Decoded lint findings of an entry.
     *
     * @param \stdClass $meta
     * @return array
     */
    public static function issues(\stdClass $meta): array {
        return $meta->lintissuesjson ? (array)json_decode($meta->lintissuesjson, true) : [];
    }
}
