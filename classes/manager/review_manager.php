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

use core_question\local\bank\question_version_status;
use qbank_academictoolkit\event\question_approved;
use qbank_academictoolkit\event\question_returned;
use qbank_academictoolkit\event\questions_retired;
use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Draft review workflow, reviewer assignment and retirement to the revision pool.
 *
 * The ready/draft state is core's question_versions.status, so the result stays
 * meaningful without this plugin.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_manager {
    /** @var string Approved decision. */
    public const DECISION_APPROVED = 'approved';
    /** @var string Returned decision. */
    public const DECISION_RETURNED = 'returned';
    /** @var int Longest comment, in characters. */
    public const MAX_COMMENT = 5000;

    /**
     * Refuse decisions about deleted questions, and comments without an end.
     *
     * Moodle keeps a deleted question with the status "hidden" while a quiz uses it. A decision would bring it back to the bank.
     *
     * @param \stdClass $question
     * @param string $comment
     */
    protected static function require_reviewable(\stdClass $question, string $comment): void {
        global $DB;
        // Not from the question data: Moodle keeps them in a cache when it hides a question.
        $status = $DB->get_field('question_versions', 'status', ['questionid' => $question->id]);
        if ($status === question_version_status::QUESTION_STATUS_HIDDEN) {
            throw new \moodle_exception('errorquestiondeleted', toolkit::COMPONENT);
        }
        if (\core_text::strlen($comment) > self::MAX_COMMENT) {
            throw new \moodle_exception('errorcommenttoolong', toolkit::COMPONENT, '', self::MAX_COMMENT);
        }
    }

    /**
     * Approve a draft: lint must not block it, then the version becomes ready.
     *
     * @param int $questionid
     * @param string $comment
     * @return \stdClass the question data after the change
     * @throws \moodle_exception when strict mode blocks it
     */
    public static function approve(int $questionid, string $comment = ''): \stdClass {
        global $DB;
        $question = \question_bank::load_question_data($questionid);
        self::require_reviewable($question, $comment);
        $context = \context::instance_by_id((int)$question->contextid);
        $meta = linter_engine::lint_and_store($questionid);
        $thresholds = profile_manager::get_profile($context)->thresholds;
        if ($meta->lintstatus === toolkit::LINT_ERROR && !empty($thresholds['block_ready_on_lint_error'])) {
            throw new \moodle_exception('errorblockedbylint', toolkit::COMPONENT);
        }
        $DB->set_field(
            'question_versions',
            'status',
            question_version_status::QUESTION_STATUS_READY,
            ['questionid' => $questionid]
        );
        self::record($question, self::DECISION_APPROVED, $comment);
        \question_bank::notify_question_edited($questionid);

        \core\event\question_updated::create_from_question_instance($question, $context)->trigger();
        question_approved::fire([
            'context' => $context,
            'objectid' => $questionid,
            'relateduserid' => (int)$question->createdby ?: null,
        ]);
        self::notify_author($question, self::DECISION_APPROVED, $comment);
        return \question_bank::load_question_data($questionid);
    }

    /**
     * Return a question to its author as draft with a comment.
     *
     * @param int $questionid
     * @param string $comment required explanation
     * @return \stdClass
     */
    public static function return_to_author(int $questionid, string $comment): \stdClass {
        global $DB;
        $comment = trim($comment);
        if ($comment === '') {
            throw new \moodle_exception('errorcommentrequired', toolkit::COMPONENT);
        }
        $question = \question_bank::load_question_data($questionid);
        self::require_reviewable($question, $comment);
        $context = \context::instance_by_id((int)$question->contextid);
        $DB->set_field(
            'question_versions',
            'status',
            question_version_status::QUESTION_STATUS_DRAFT,
            ['questionid' => $questionid]
        );
        self::record($question, self::DECISION_RETURNED, $comment);
        \question_bank::notify_question_edited($questionid);

        \core\event\question_updated::create_from_question_instance($question, $context)->trigger();
        question_returned::fire([
            'context' => $context,
            'objectid' => $questionid,
            'relateduserid' => (int)$question->createdby ?: null,
        ]);
        self::notify_author($question, self::DECISION_RETURNED, $comment);
        return \question_bank::load_question_data($questionid);
    }

    /**
     * Store a decision.
     *
     * @param \stdClass $question
     * @param string $decision
     * @param string $comment
     */
    protected static function record(\stdClass $question, string $decision, string $comment): void {
        global $DB;
        $DB->insert_record('qbank_academictoolkit_review', (object)[
            'questionbankentryid' => (int)$question->questionbankentryid,
            'questionid' => (int)$question->id,
            'userid' => toolkit::actor(),
            'decision' => $decision,
            'reviewcomment' => $comment === '' ? null : $comment,
            'timecreated' => time(),
        ]);
    }

    /**
     * Whether somebody may still be told about questions of a bank: they can enter its course and see the toolkit there.
     *
     * @param \stdClass|false $user
     * @param \context $bankcontext
     * @return bool
     */
    public static function can_be_told($user, \context $bankcontext): bool {
        $coursecontext = $bankcontext->get_course_context(false);
        return $user && !$user->deleted && !$user->suspended && $coursecontext
            && has_capability('qbank/academictoolkit:view', $bankcontext, $user)
            && can_access_course(get_course($coursecontext->instanceid), $user, '', true);
    }

    /**
     * Tell the author about the decision, unless they made it themselves.
     *
     * @param \stdClass $question
     * @param string $decision
     * @param string $comment
     */
    protected static function notify_author(\stdClass $question, string $decision, string $comment): void {
        global $USER;
        $authorid = (int)$question->createdby;
        if (!$authorid || $authorid === (int)$USER->id) {
            return;
        }
        $author = \core_user::get_user($authorid);
        if (!self::can_be_told($author, \context::instance_by_id((int)$question->contextid))) {
            return;
        }
        $name = format_string($question->name, true, ['escape' => false]);
        $a = (object)['name' => $name, 'comment' => $comment, 'reviewer' => fullname($USER)];
        $message = new \core\message\message();
        $message->component = toolkit::COMPONENT;
        $message->name = 'reviewdecision';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $author;
        $message->subject = get_string('msgreview' . $decision . 'subject', toolkit::COMPONENT, $a);
        $message->fullmessage = get_string('msgreview' . $decision . 'body', toolkit::COMPONENT, $a);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/question/bank/previewquestion/preview.php', ['id' => $question->id]))->out(false);
        $message->contexturlname = $name;
        message_send($message);
    }

    /**
     * Latest review decisions of an entry.
     *
     * @param int $entryid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function history(int $entryid, int $limit = 5): array {
        global $DB;
        return array_values($DB->get_records(
            'qbank_academictoolkit_review',
            ['questionbankentryid' => $entryid],
            'timecreated DESC, id DESC',
            '*',
            0,
            $limit
        ));
    }

    /**
     * Assign a reviewer to entries (0 clears).
     *
     * @param int[] $entryids
     * @param int $reviewerid
     * @param \context $bankcontext
     * @return int entries changed
     */
    public static function assign_reviewer(array $entryids, int $reviewerid, \context $bankcontext): int {
        if ($reviewerid && !has_capability('qbank/academictoolkit:approveitems', $bankcontext, $reviewerid)) {
            throw new \moodle_exception('errorreviewercap', toolkit::COMPONENT);
        }
        $latest = coverage_manager::latest_questions($entryids, (int)$bankcontext->id);
        foreach (array_keys($latest) as $entryid) {
            entry_meta::update($entryid, ['revieweruserid' => $reviewerid ?: null]);
        }
        return count($latest);
    }

    /**
     * Users who may review in a bank, for the reviewer menu.
     *
     * @param \context $bankcontext
     * @return array userid => full name
     */
    public static function reviewer_menu(\context $bankcontext): array {
        $users = get_users_by_capability(
            $bankcontext,
            'qbank/academictoolkit:approveitems',
            'u.id, ' . implode(', ', \core_user\fields::get_name_fields(true)),
            'u.lastname ASC, u.firstname ASC',
            0,
            200
        );
        $menu = [];
        foreach ($users as $user) {
            $menu[(int)$user->id] = fullname($user);
        }
        return $menu;
    }

    /**
     * Move questions to the revision pool category and set them to draft.
     *
     * @param int[] $questionids selected versions
     * @param \context $bankcontext
     * @return int questions retired
     */
    public static function retire(array $questionids, \context $bankcontext): int {
        global $DB;
        $questionids = array_values(array_unique(array_map('intval', $questionids)));
        if (!$questionids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED);
        $params['contextid'] = $bankcontext->id;
        // Only questions of this bank; the latest version of each entry carries the draft status.
        $rows = $DB->get_records_sql("SELECT q.id, qv.questionbankentryid
                                        FROM {question} q
                                        JOIN {question_versions} qv ON qv.questionid = q.id
                                        JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                        JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                       WHERE q.id $insql AND qc.contextid = :contextid", $params);
        if (!$rows) {
            return 0;
        }
        foreach ($rows as $row) {
            question_require_capability_on((int)$row->id, 'move');
            question_require_capability_on((int)$row->id, 'edit');
        }
        $pool = self::revision_pool($bankcontext);
        $entryids = array_map(fn($r) => (int)$r->questionbankentryid, $rows);
        $latest = coverage_manager::latest_questions($entryids, (int)$bankcontext->id);

        $transaction = $DB->start_delegated_transaction();
        question_move_questions_to_category(array_keys($rows), $pool->id);
        [$insql, $params] = $DB->get_in_or_equal(array_values($latest), SQL_PARAMS_NAMED);
        $DB->set_field_select(
            'question_versions',
            'status',
            question_version_status::QUESTION_STATUS_DRAFT,
            "questionid $insql",
            $params
        );
        $transaction->allow_commit();

        foreach ($latest as $questionid) {
            \question_bank::notify_question_edited($questionid);
        }
        coverage_manager::purge((int)$bankcontext->id);
        questions_retired::fire(['context' => $bankcontext, 'other' => ['count' => count($rows)]]);
        return count($rows);
    }

    /**
     * Find or create the revision pool category at the top of the bank.
     *
     * @param \context $bankcontext
     * @return \stdClass
     */
    public static function revision_pool(\context $bankcontext): \stdClass {
        global $DB;
        $top = question_get_top_category($bankcontext->id, true);
        $name = get_string('revisionpool', toolkit::COMPONENT);
        $existing = $DB->get_record('question_categories', ['contextid' => $bankcontext->id, 'parent' => $top->id,
            'name' => $name]);
        if ($existing) {
            return $existing;
        }
        $id = (new \core_question\category_manager())->add_category(
            $top->id . ',' . $bankcontext->id,
            $name,
            get_string('revisionpoolinfo', toolkit::COMPONENT)
        );
        return $DB->get_record('question_categories', ['id' => $id], '*', MUST_EXIST);
    }
}
