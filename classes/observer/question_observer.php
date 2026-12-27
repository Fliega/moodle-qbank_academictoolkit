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

namespace qbank_academictoolkit\observer;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\linter_engine;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Keeps lint results, mirrored tags and plugin data in step with core question events.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_observer {
    /**
     * A question was created or edited (a new version is a new question id).
     *
     * Linting a single question is fast (a few milliseconds), so it runs inline and the
     * badge is current when the teacher returns to the bank.
     *
     * @param \core\event\base $event
     */
    public static function question_saved(\core\event\base $event): void {
        global $DB;
        if (!toolkit::is_enabled() || empty($event->objectid)) {
            return;
        }
        $questionid = (int)$event->objectid;
        if (!$DB->record_exists('question_versions', ['questionid' => $questionid])) {
            return;
        }
        // The gaps of a Cloze question are saved first, as questions of their own. They are not part of the bank list.
        if ((int)$DB->get_field('question', 'parent', ['id' => $questionid]) !== 0) {
            return;
        }
        try {
            $meta = linter_engine::lint_and_store($questionid);
        } catch (\Throwable $e) {
            // Never break saving a question because of the overlay; leave a trace for developers.
            debugging('Academic Toolkit could not lint question ' . $questionid . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            return;
        }
        if ($event instanceof \core\event\question_created) {
            self::apply_pretag((int)$meta->questionbankentryid, (int)$event->contextid);
            $meta = entry_meta::get((int)$meta->questionbankentryid);
        }
        // New versions may come without the mirrored tags (e.g. created by import); restore them.
        if (($meta->outcomecode || $meta->bloomlevel) && $event->contextid) {
            $context = \context::instance_by_id((int)$event->contextid, IGNORE_MISSING);
            if ($context) {
                coverage_manager::sync_tags($questionid, $context, null, null, $meta->outcomecode, $meta->bloomlevel);
                coverage_manager::purge((int)$context->id);
            }
        }
    }

    /**
     * A question version was deleted: drop entry data once the entry itself is gone.
     *
     * @param \core\event\base $event
     */
    public static function question_deleted(\core\event\base $event): void {
        global $DB;
        // The version row is gone already; remove metadata of entries that no longer exist.
        $sql = "SELECT m.questionbankentryid
                  FROM {qbank_academictoolkit_entry_meta} m
             LEFT JOIN {question_bank_entries} qbe ON qbe.id = m.questionbankentryid
                 WHERE qbe.id IS NULL";
        $orphans = $DB->get_fieldset_sql($sql, [], 0, 1000);
        if ($orphans) {
            [$insql, $params] = $DB->get_in_or_equal($orphans);
            $DB->delete_records_select('qbank_academictoolkit_entry_meta', "questionbankentryid $insql", $params);
            $DB->delete_records_select('qbank_academictoolkit_psychometrics', "questionbankentryid $insql", $params);
            $DB->delete_records_select('qbank_academictoolkit_review', "questionbankentryid $insql", $params);
        }
        if ($event->contextid) {
            coverage_manager::purge((int)$event->contextid);
        }
    }

    /**
     * A course module was deleted: remove profile and blueprints of its context.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        $contextid = (int)$event->contextid;
        $DB->delete_records('qbank_academictoolkit_bank_profile', ['contextid' => $contextid]);
        $DB->delete_records('qbank_academictoolkit_blueprints', ['contextid' => $contextid]);
        profile_manager::purge($contextid);
        coverage_manager::purge($contextid);
    }

    /**
     * Tag a new question with the coverage cell the teacher started from.
     *
     * The coverage matrix stores the cell in the session; the next question created in the
     * same bank within the hour receives it, then the marker is cleared.
     *
     * @param int $entryid
     * @param int $contextid
     */
    protected static function apply_pretag(int $entryid, int $contextid): void {
        global $SESSION;
        $pretag = $SESSION->qbank_academictoolkit_pretag ?? null;
        if (!$pretag || (int)$pretag->contextid !== $contextid) {
            return;
        }
        unset($SESSION->qbank_academictoolkit_pretag);
        if ((int)$pretag->expires < time()) {
            return;
        }
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if ($context) {
            coverage_manager::assign($context, [$entryid], (string)$pretag->code, (int)$pretag->bloom ?: null);
        }
    }
}
