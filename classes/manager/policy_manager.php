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

use qbank_academictoolkit\event\policy_assigned;
use qbank_academictoolkit\event\policy_created;
use qbank_academictoolkit\event\policy_deleted;
use qbank_academictoolkit\event\policy_updated;
use qbank_academictoolkit\local\toolkit;

/**
 * Institutional policy presets and their assignment to course categories.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_manager {
    /**
     * All presets, sorted by name.
     *
     * @return \stdClass[]
     */
    public static function get_policies(): array {
        global $DB;
        $policies = $DB->get_records('qbank_academictoolkit_policy', null, 'name ASC');
        foreach ($policies as $policy) {
            $policy->id = (int)$policy->id;
            $policy->config = $policy->configjson ? (array)json_decode($policy->configjson, true) : [];
        }
        return $policies;
    }

    /**
     * Create or update a preset.
     *
     * @param \stdClass $data id (0 for new), name, purpose (empty for none) and threshold values
     * @return int policy id
     */
    public static function save_policy(\stdClass $data): int {
        global $DB;
        $name = toolkit::clean_name((string)($data->name ?? ''));
        if ($name === '') {
            throw new \moodle_exception('errorpolicyname', toolkit::COMPONENT);
        }
        $purpose = (string)($data->purpose ?? '');
        if ($purpose !== '' && !in_array($purpose, profile_manager::PURPOSES, true)) {
            throw new \moodle_exception('errorunknownpurpose', toolkit::COMPONENT, '', s($purpose));
        }
        $duplicate = $DB->get_field_select(
            'qbank_academictoolkit_policy',
            'id',
            $DB->sql_equal('name', ':name', false) . ' AND id <> :id',
            ['name' => $name, 'id' => (int)($data->id ?? 0)]
        );
        if ($duplicate) {
            throw new \moodle_exception('errorpolicyduplicate', toolkit::COMPONENT, '', s($name));
        }
        $record = (object)[
            'name' => $name,
            'purpose' => $purpose === '' ? null : $purpose,
            'configjson' => json_encode(profile_manager::clean_thresholds((array)$data)),
            'usermodified' => toolkit::actor(),
            'timemodified' => time(),
        ];
        // A policy that somebody else has deleted meanwhile is stored as a new one.
        if (!empty($data->id) && $DB->record_exists('qbank_academictoolkit_policy', ['id' => (int)$data->id])) {
            $record->id = (int)$data->id;
            $DB->update_record('qbank_academictoolkit_policy', $record);
            profile_manager::purge_all();
            policy_updated::fire(['context' => \context_system::instance(), 'objectid' => $record->id]);
            return $record->id;
        }
        $record->timecreated = $record->timemodified;
        $id = (int)$DB->insert_record('qbank_academictoolkit_policy', $record);
        policy_created::fire(['context' => \context_system::instance(), 'objectid' => $id]);
        return $id;
    }

    /**
     * Delete a preset and its category assignments. A second click finds nothing any more, which is no fault.
     *
     * @param int $id
     */
    public static function delete_policy(int $id): void {
        global $DB;
        $record = $DB->get_record('qbank_academictoolkit_policy', ['id' => $id]);
        if (!$record) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('qbank_academictoolkit_policy_cat', ['policyid' => $id]);
        $DB->delete_records('qbank_academictoolkit_policy', ['id' => $id]);
        $transaction->allow_commit();
        profile_manager::purge_all();
        $event = policy_deleted::create(['context' => \context_system::instance(), 'objectid' => $id]);
        $event->add_record_snapshot('qbank_academictoolkit_policy', $record);
        $event->trigger();
    }

    /**
     * Assign a preset to a course category, or remove the assignment (policyid 0).
     *
     * @param int $categoryid
     * @param int $policyid
     * @param bool $locked
     */
    public static function assign(int $categoryid, int $policyid, bool $locked): void {
        global $DB;
        $context = \context_coursecat::instance($categoryid);
        $existing = $DB->get_record('qbank_academictoolkit_policy_cat', ['coursecategoryid' => $categoryid]);
        if ($policyid === 0) {
            if ($existing) {
                $DB->delete_records('qbank_academictoolkit_policy_cat', ['id' => $existing->id]);
            }
        } else {
            $DB->get_record('qbank_academictoolkit_policy', ['id' => $policyid], 'id', MUST_EXIST);
            $record = (object)[
                'policyid' => $policyid,
                'coursecategoryid' => $categoryid,
                'locked' => (int)$locked,
                'usermodified' => toolkit::actor(),
                'timemodified' => time(),
            ];
            if ($existing) {
                $record->id = $existing->id;
                $DB->update_record('qbank_academictoolkit_policy_cat', $record);
            } else {
                $DB->insert_record('qbank_academictoolkit_policy_cat', $record);
            }
        }
        profile_manager::purge_all();
        policy_assigned::fire([
            'context' => $context,
            'other' => ['policyid' => $policyid, 'locked' => (int)$locked],
        ]);
    }

    /**
     * Current assignments with category and policy names.
     *
     * @return \stdClass[]
     */
    public static function get_assignments(): array {
        global $DB;
        $sql = "SELECT pc.id, pc.policyid, pc.coursecategoryid, pc.locked, p.name AS policyname, cc.name AS categoryname
                  FROM {qbank_academictoolkit_policy_cat} pc
                  JOIN {qbank_academictoolkit_policy} p ON p.id = pc.policyid
                  JOIN {course_categories} cc ON cc.id = pc.coursecategoryid
              ORDER BY cc.sortorder";
        return array_values($DB->get_records_sql($sql));
    }

    /**
     * Nearest category policy above a context, or null.
     *
     * @param \context $context
     * @return \stdClass|null with name, purpose, locked and config
     */
    public static function policy_for_context(\context $context): ?\stdClass {
        global $DB;
        $categoryids = [];
        // Parent contexts come nearest first.
        foreach ($context->get_parent_contexts(true) as $parent) {
            if ($parent->contextlevel == CONTEXT_COURSECAT) {
                $categoryids[] = (int)$parent->instanceid;
            }
        }
        if (!$categoryids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($categoryids, SQL_PARAMS_NAMED);
        $sql = "SELECT pc.coursecategoryid, pc.locked, p.id, p.name, p.purpose, p.configjson
                  FROM {qbank_academictoolkit_policy_cat} pc
                  JOIN {qbank_academictoolkit_policy} p ON p.id = pc.policyid
                 WHERE pc.coursecategoryid $insql";
        $rows = $DB->get_records_sql($sql, $params);
        foreach ($categoryids as $categoryid) {
            if (isset($rows[$categoryid])) {
                $row = $rows[$categoryid];
                return (object)[
                    'id' => (int)$row->id,
                    'name' => $row->name,
                    'purpose' => $row->purpose,
                    'locked' => (bool)$row->locked,
                    'config' => $row->configjson ? (array)json_decode($row->configjson, true) : [],
                ];
            }
        }
        return null;
    }
}
