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

namespace qbank_academictoolkit\task;

use qbank_academictoolkit\event\hygiene_completed;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;

/**
 * Weekly exposure stamping, term tags and flagging of worn-out items.
 *
 * Every quiz whose close date passed since the last run counts as one exposure of each
 * question placed in it. Items over the exposure limit or under the critical
 * discrimination are reported to their authors, one message per author.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class semester_hygiene_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskhygiene', 'qbank_academictoolkit');
    }

    /**
     * Term label for a timestamp, e.g. 2026-fall.
     *
     * @param int $time
     * @return string
     */
    public static function term_label(int $time): string {
        $month = (int)userdate($time, '%m', 99, false, false);
        $year = userdate($time, '%Y', 99, false, false);
        $term = $month <= 5 ? 'spring' : ($month <= 8 ? 'summer' : 'fall');
        return $year . '-' . $term;
    }

    /**
     * Run the hygiene pass.
     */
    public function execute() {
        global $DB;
        if (!toolkit::is_enabled()) {
            mtrace('Academic Toolkit is disabled, nothing to do.');
            return;
        }
        // Deleting a whole course sends no event for its banks.
        foreach (['qbank_academictoolkit_bank_profile', 'qbank_academictoolkit_blueprints'] as $table) {
            $DB->delete_records_select($table, 'NOT EXISTS (SELECT 1 FROM {context} c WHERE c.id = {' . $table . '}.contextid)');
        }

        $now = time();
        // A run that failed while it sent the messages has counted the quizzes already.
        $flaggeduntil = get_config(toolkit::COMPONENT, 'lastflagged');
        if ($flaggeduntil === false) {
            // Versions up to 1.1.1 had one time for both.
            $flaggeduntil = (int)get_config(toolkit::COMPONENT, 'lasthygiene');
            set_config('lastflagged', $flaggeduntil, toolkit::COMPONENT);
        }
        $since = (int)get_config(toolkit::COMPONENT, 'lasthygiene');
        if (!$since) {
            // First run: look back one year so recent exams count.
            $since = $now - YEARSECS;
        }

        $sql = "SELECT qr.questionbankentryid, q.id AS quizid, q.timeclose
                  FROM {quiz} q
                  JOIN {quiz_slots} qs ON qs.quizid = q.id
                  JOIN {question_references} qr ON qr.itemid = qs.id AND qr.component = :component AND qr.questionarea = :area
                 WHERE q.timeclose > :since AND q.timeclose <= :now
                   AND EXISTS (SELECT 1 FROM {quiz_attempts} qa WHERE qa.quiz = q.id AND qa.preview = 0)
              ORDER BY q.timeclose ASC";
        $exposures = [];
        $rs = $DB->get_recordset_sql($sql, ['component' => 'mod_quiz', 'area' => 'slot', 'since' => $since, 'now' => $now]);
        foreach ($rs as $row) {
            $entry = (int)$row->questionbankentryid;
            $exposures[$entry]['count'] = ($exposures[$entry]['count'] ?? 0) + 1;
            $exposures[$entry]['last'] = max($exposures[$entry]['last'] ?? 0, (int)$row->timeclose);
        }
        $rs->close();

        $metas = entry_meta::get_many(array_keys($exposures));
        // The exams and the time until which they are counted are stored together, so that no exam counts twice.
        $transaction = $DB->start_delegated_transaction();
        $tagsenabled = \core_tag_tag::is_enabled('core_question', 'question');
        foreach ($exposures as $entryid => $exposure) {
            $meta = $metas[$entryid];
            entry_meta::update($entryid, [
                'lastexposedtime' => max($meta->lastexposedtime, $exposure['last']),
                'exposurecount' => $meta->exposurecount + $exposure['count'],
            ]);
            if ($tagsenabled) {
                $this->tag_latest($entryid, 'used-' . self::term_label($exposure['last']));
            }
        }

        set_config('lasthygiene', $now, toolkit::COMPONENT);
        $transaction->allow_commit();

        $flagged = $this->flag_items((int)$flaggeduntil);
        set_config('lastflagged', $now, toolkit::COMPONENT);
        mtrace(sprintf('Stamped exposure on %d entries, flagged %d entries.', count($exposures), $flagged));
        hygiene_completed::fire(toolkit::automatic_event_data(['exposed' => count($exposures), 'flagged' => $flagged]));
    }

    /**
     * Add a tag to the latest version of an entry.
     *
     * @param int $entryid
     * @param string $tag
     */
    protected function tag_latest(int $entryid, string $tag): void {
        global $DB;
        $row = $DB->get_record_sql("SELECT qv.questionid, qc.contextid
                                      FROM {question_versions} qv
                                      JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                      JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                     WHERE qv.questionbankentryid = ?
                                  ORDER BY qv.version DESC", [$entryid], IGNORE_MULTIPLE);
        if ($row) {
            \core_tag_tag::add_item_tag(
                'core_question',
                'question',
                (int)$row->questionid,
                \context::instance_by_id((int)$row->contextid),
                $tag
            );
        }
    }

    /**
     * Notify authors of items over the exposure limit or under the critical discrimination.
     *
     * Only entries whose exposure or statistics changed since the previous run are checked,
     * so an item is reported again only when there is new evidence against it.
     *
     * @param int $since time of the previous run
     * @return int entries flagged
     */
    protected function flag_items(int $since): int {
        global $DB;
        $sql = "SELECT qbe.id AS entryid, q.id AS questionid, q.name, q.createdby, qc.contextid,
                       m.exposurecount, m.timemodified AS metatime, p.discriminationindex, p.attemptcount,
                       p.timemodified AS statstime
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
             LEFT JOIN {qbank_academictoolkit_psychometrics} p ON p.questionbankentryid = qbe.id
                 WHERE qv.status <> :hidden
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
                   AND ((m.timemodified > :since1 AND m.exposurecount > 0) OR (p.timemodified > :since2 AND p.attemptcount > 0))";
        $rs = $DB->get_recordset_sql($sql, ['hidden' => 'hidden', 'since1' => $since, 'since2' => $since]);
        $byauthor = [];
        $count = 0;
        foreach ($rs as $row) {
            $context = \context::instance_by_id((int)$row->contextid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $thresholds = profile_manager::get_profile($context)->thresholds;
            $reasons = [];
            if ((int)$row->exposurecount > $thresholds['max_exposure']) {
                $reasons[] = get_string('flagexposure', toolkit::COMPONENT, (int)$row->exposurecount);
            }
            if (
                $row->discriminationindex !== null && (int)$row->attemptcount > 0
                    && (float)$row->discriminationindex < $thresholds['critical_discrimination']
            ) {
                $reasons[] = get_string('flagdiscrimination', toolkit::COMPONENT, format_float($row->discriminationindex, 2));
            }
            if (!$reasons || empty($row->createdby)) {
                continue;
            }
            $name = format_string($row->name, true, ['escape' => false]);
            $byauthor[(int)$row->createdby][$context->id][] = $name . ': ' . implode('; ', $reasons);
            $count++;
        }
        $rs->close();

        foreach ($byauthor as $userid => $banks) {
            $user = \core_user::get_user($userid);
            $lines = [];
            foreach ($banks as $contextid => $banklines) {
                if (review_manager::can_be_told($user, \context::instance_by_id($contextid))) {
                    $lines = array_merge($lines, $banklines);
                }
            }
            if (!$lines) {
                continue;
            }
            $message = new \core\message\message();
            $message->component = toolkit::COMPONENT;
            $message->name = 'itemflagged';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = toolkit::count_string('msgflagged_subject', count($lines));
            $message->fullmessage = get_string('msgflagged_body', toolkit::COMPONENT, implode("\n", $lines));
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            message_send($message);
        }
        return $count;
    }
}
