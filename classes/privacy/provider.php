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

namespace qbank_academictoolkit\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use qbank_academictoolkit\local\toolkit;

/**
 * Privacy provider.
 *
 * Item statistics are anonymous aggregates and hold no personal data. Personal data are
 * the reviewer assignment, review decisions with comments, the last editor of bank
 * profiles, blueprints and policies, and one user preference.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string Component. */
    private const C = 'qbank_academictoolkit';

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('qbank_academictoolkit_entry_meta', [
            'revieweruserid' => 'privacy:metadata:qbank_academictoolkit_entry_meta:revieweruserid',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:qbank_academictoolkit_entry_meta');
        $collection->add_database_table('qbank_academictoolkit_review', [
            'userid' => 'privacy:metadata:qbank_academictoolkit_review:userid',
            'decision' => 'privacy:metadata:qbank_academictoolkit_review:decision',
            'reviewcomment' => 'privacy:metadata:qbank_academictoolkit_review:reviewcomment',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:qbank_academictoolkit_review');
        $collection->add_database_table('qbank_academictoolkit_blueprints', [
            'usermodified' => 'privacy:metadata:usermodified',
            'name' => 'privacy:metadata:qbank_academictoolkit_blueprints:name',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:qbank_academictoolkit_blueprints');
        $collection->add_database_table('qbank_academictoolkit_bank_profile', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:qbank_academictoolkit_bank_profile');
        $collection->add_database_table('qbank_academictoolkit_policy', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:qbank_academictoolkit_policy');
        $collection->add_database_table('qbank_academictoolkit_policy_cat', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:qbank_academictoolkit_policy_cat');
        $collection->add_user_preference('qbank_academictoolkit_expandall', 'privacy:metadata:preference:expandall');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * SQL fragments listing per-context data of a user: [sql selecting contextid, params].
     *
     * @param int $userid
     * @return array
     */
    protected static function context_queries(int $userid): array {
        $entryctx = "SELECT qc.contextid
                       FROM {question_bank_entries} qbe
                       JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid";
        return [
            ["$entryctx JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id WHERE m.revieweruserid = :u1",
                ['u1' => $userid]],
            [
                "$entryctx JOIN {qbank_academictoolkit_review} r ON r.questionbankentryid = qbe.id WHERE r.userid = :u2",
                ['u2' => $userid],
            ],
            ["SELECT contextid FROM {qbank_academictoolkit_blueprints} WHERE usermodified = :u3", ['u3' => $userid]],
            ["SELECT contextid FROM {qbank_academictoolkit_bank_profile} WHERE usermodified = :u4", ['u4' => $userid]],
            ["SELECT ctx.id FROM {context} ctx WHERE ctx.contextlevel = :sys AND EXISTS
                (SELECT 1 FROM {qbank_academictoolkit_policy} p WHERE p.usermodified = :u5)",
                ['sys' => CONTEXT_SYSTEM, 'u5' => $userid]],
            ["SELECT ctx.id FROM {qbank_academictoolkit_policy_cat} pc
                JOIN {context} ctx ON ctx.instanceid = pc.coursecategoryid AND ctx.contextlevel = :cat
               WHERE pc.usermodified = :u6", ['cat' => CONTEXT_COURSECAT, 'u6' => $userid]],
        ];
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::context_queries($userid) as [$sql, $params]) {
            $contextlist->add_from_sql($sql, $params);
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        $params = ['contextid' => $context->id];
        if ($context->contextlevel == CONTEXT_MODULE) {
            $join = "FROM {question_bank_entries} qbe
                     JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid";
            $userlist->add_from_sql('revieweruserid', "SELECT m.revieweruserid $join
                JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
               WHERE qc.contextid = :contextid", $params);
            $userlist->add_from_sql('userid', "SELECT r.userid $join
                JOIN {qbank_academictoolkit_review} r ON r.questionbankentryid = qbe.id WHERE qc.contextid = :contextid", $params);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {qbank_academictoolkit_blueprints}
                WHERE contextid = :contextid", $params);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {qbank_academictoolkit_bank_profile}
                WHERE contextid = :contextid", $params);
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {qbank_academictoolkit_policy}", []);
        } else if ($context->contextlevel == CONTEXT_COURSECAT) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {qbank_academictoolkit_policy_cat}
                WHERE coursecategoryid = :catid", ['catid' => $context->instanceid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $path = [get_string('pluginname', self::C)];
            if ($context->contextlevel == CONTEXT_MODULE) {
                $sql = "SELECT r.id, q.name, r.decision, r.reviewcomment, r.timecreated
                          FROM {qbank_academictoolkit_review} r
                          JOIN {question_bank_entries} qbe ON qbe.id = r.questionbankentryid
                          JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                          JOIN {question} q ON q.id = r.questionid
                         WHERE qc.contextid = :contextid AND r.userid = :userid";
                $reviews = [];
                foreach ($DB->get_records_sql($sql, ['contextid' => $context->id, 'userid' => $userid]) as $r) {
                    $reviews[] = ['question' => format_string($r->name), 'decision' => $r->decision,
                        'comment' => (string)$r->reviewcomment, 'time' => transform::datetime($r->timecreated)];
                }
                $sql = "SELECT m.id, q.name
                          FROM {qbank_academictoolkit_entry_meta} m
                          JOIN {question_bank_entries} qbe ON qbe.id = m.questionbankentryid
                          JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                          JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                          JOIN {question} q ON q.id = qv.questionid
                         WHERE qc.contextid = :contextid AND m.revieweruserid = :userid
                           AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v
                                              WHERE v.questionbankentryid = qbe.id)";
                $assigned = array_values(array_map(
                    fn($r) => format_string($r->name),
                    $DB->get_records_sql($sql, ['contextid' => $context->id, 'userid' => $userid])
                ));
                $blueprints = array_values(array_map(
                    fn($b) => ['name' => toolkit::plain_name($b->name),
                    'timemodified' => transform::datetime($b->timemodified)],
                    $DB->get_records('qbank_academictoolkit_blueprints', ['contextid' => $context->id, 'usermodified' => $userid])
                ));
                $profile = $DB->get_record(
                    'qbank_academictoolkit_bank_profile',
                    ['contextid' => $context->id, 'usermodified' => $userid]
                );
                $data = (object)[
                    'reviews' => $reviews,
                    'assignedforreview' => $assigned,
                    'blueprints' => $blueprints,
                    'bankprofilemodified' => $profile ? transform::datetime($profile->timemodified) : null,
                ];
                if ($reviews || $assigned || $blueprints || $profile) {
                    writer::with_context($context)->export_data($path, $data);
                }
            } else if ($context->contextlevel == CONTEXT_SYSTEM) {
                $policies = array_values(array_map(
                    fn($p) => ['name' => toolkit::plain_name($p->name),
                    'timemodified' => transform::datetime($p->timemodified)],
                    $DB->get_records('qbank_academictoolkit_policy', ['usermodified' => $userid])
                ));
                if ($policies) {
                    writer::with_context($context)->export_data($path, (object)['policies' => $policies]);
                }
            } else if ($context->contextlevel == CONTEXT_COURSECAT) {
                $row = $DB->get_record('qbank_academictoolkit_policy_cat', ['coursecategoryid' => $context->instanceid,
                    'usermodified' => $userid]);
                if ($row) {
                    writer::with_context($context)->export_data($path, (object)[
                        'policyassignmentmodified' => transform::datetime($row->timemodified)]);
                }
            }
        }
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences('qbank_academictoolkit_expandall', null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                self::C,
                'qbank_academictoolkit_expandall',
                transform::yesno($value),
                get_string('privacy:metadata:preference:expandall', self::C)
            );
        }
    }

    /**
     * Remove personal data in one context, for some users or all (null).
     *
     * Review rows are deleted, because their comments are personal text; other tables keep
     * their rows and lose the user reference.
     *
     * @param \context $context
     * @param int[]|null $userids
     */
    protected static function delete_in_context(\context $context, ?array $userids): void {
        global $DB;
        $userfilter = function (string $field) use ($userids, $DB): array {
            if ($userids === null) {
                return ['', []];
            }
            [$insql, $params] = $DB->get_in_or_equal($userids ?: [-1], SQL_PARAMS_NAMED, 'pu');
            return [" AND $field $insql", $params];
        };
        if ($context->contextlevel == CONTEXT_MODULE) {
            $entries = "SELECT qbe.id FROM {question_bank_entries} qbe
                          JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                         WHERE qc.contextid = :contextid";
            [$u, $p] = $userfilter('userid');
            $DB->delete_records_select(
                'qbank_academictoolkit_review',
                "questionbankentryid IN ($entries)$u",
                ['contextid' => $context->id] + $p
            );
            [$u, $p] = $userfilter('revieweruserid');
            $DB->set_field_select(
                'qbank_academictoolkit_entry_meta',
                'revieweruserid',
                null,
                "questionbankentryid IN ($entries)" . ($u ?: ' AND revieweruserid IS NOT NULL'),
                ['contextid' => $context->id] + $p
            );
            [$u, $p] = $userfilter('usermodified');
            $DB->set_field_select(
                'qbank_academictoolkit_blueprints',
                'usermodified',
                0,
                "contextid = :contextid$u",
                ['contextid' => $context->id] + $p
            );
            $DB->set_field_select(
                'qbank_academictoolkit_bank_profile',
                'usermodified',
                0,
                "contextid = :contextid$u",
                ['contextid' => $context->id] + $p
            );
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            [$u, $p] = $userfilter('usermodified');
            $DB->set_field_select('qbank_academictoolkit_policy', 'usermodified', 0, '1 = 1' . $u, $p);
        } else if ($context->contextlevel == CONTEXT_COURSECAT) {
            [$u, $p] = $userfilter('usermodified');
            $DB->set_field_select(
                'qbank_academictoolkit_policy_cat',
                'usermodified',
                0,
                "coursecategoryid = :catid$u",
                ['catid' => $context->instanceid] + $p
            );
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        self::delete_in_context($context, null);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_in_context($context, [$userid]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_in_context($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }
}
