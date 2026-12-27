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

use qbank_academictoolkit\event\readiness_reminder_sent;
use qbank_academictoolkit\local\toolkit;

/**
 * Department readiness figures across all question banks of a course category.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rollup_manager {
    /** @var int Maximum courses listed on the dashboard. */
    public const MAX_COURSES = 500;

    /**
     * Readiness per course below a category (all depths).
     *
     * @param \context_coursecat $catcontext
     * @return array ['courses' => list, 'totals' => array]
     */
    public static function courses(\context_coursecat $catcontext): array {
        global $DB;
        $thresholds = profile_manager::site_defaults();
        if ($policy = policy_manager::policy_for_context($catcontext)) {
            $thresholds = array_merge($thresholds, profile_manager::clean_thresholds($policy->config));
        }
        $params = [
            'path' => $catcontext->path . '/%',
            'modlevel' => CONTEXT_MODULE,
            'ready' => 'ready',
            'hidden' => 'hidden',
            'mindisc' => $thresholds['min_discrimination'],
            'linterror' => toolkit::LINT_ERROR,
        ];
        $sql = "SELECT cm.course,
                       COUNT(1) AS total,
                       SUM(CASE WHEN qv.status = :ready THEN 1 ELSE 0 END) AS ready,
                       SUM(CASE WHEN m.lintstatus = :linterror THEN 1 ELSE 0 END) AS linterrors,
                       SUM(CASE WHEN p.attemptcount > 0 AND p.discriminationindex < :mindisc THEN 1 ELSE 0 END) AS lowdisc,
                       SUM(CASE WHEN m.outcomecode IS NOT NULL THEN 1 ELSE 0 END) AS mapped
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {context} ctx ON ctx.id = qc.contextid AND ctx.contextlevel = :modlevel
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
             LEFT JOIN {qbank_academictoolkit_psychometrics} p ON p.questionbankentryid = qbe.id
                 WHERE " . $DB->sql_like('ctx.path', ':path') . "
                   AND qv.status <> :hidden
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
              GROUP BY cm.course";
        $rows = $DB->get_records_sql($sql, $params, 0, self::MAX_COURSES);
        if (!$rows) {
            return ['courses' => [], 'totals' => self::totals([])];
        }
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $courses = $DB->get_records_select('course', "id $insql", $inparams, 'fullname ASC', 'id, fullname, shortname');
        $list = [];
        foreach ($courses as $course) {
            $row = $rows[$course->id];
            $total = (int)$row->total;
            $ready = (int)$row->ready;
            $errors = (int)$row->linterrors;
            $readiness = $total ? round(100 * max(0, $ready - $errors) / $total, 1) : 0.0;
            $list[] = [
                'courseid' => (int)$course->id,
                'fullname' => format_string(
                    $course->fullname,
                    true,
                    ['context' => \context_course::instance($course->id), 'escape' => false]
                ),
                'shortname' => format_string($course->shortname, true, ['escape' => false]),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'total' => $total,
                'ready' => $ready,
                'linterrors' => $errors,
                'lowdisc' => (int)$row->lowdisc,
                'mapped' => (int)$row->mapped,
                'locoverage' => $total ? round(100 * (int)$row->mapped / $total, 1) : 0.0,
                'readiness' => $readiness,
                'below' => $readiness < 80,
            ];
        }
        return ['courses' => $list, 'totals' => self::totals($list)];
    }

    /**
     * Category totals.
     *
     * @param array $courses
     * @return array
     */
    protected static function totals(array $courses): array {
        $total = array_sum(array_column($courses, 'total'));
        return [
            'courses' => count($courses),
            'total' => $total,
            'ready' => array_sum(array_column($courses, 'ready')),
            'linterrors' => array_sum(array_column($courses, 'linterrors')),
            'lowdisc' => array_sum(array_column($courses, 'lowdisc')),
            'locoverage' => $total ? round(100 * array_sum(array_column($courses, 'mapped')) / $total, 1) : 0.0,
            'below' => count(array_filter($courses, fn($c) => $c['below'])),
        ];
    }

    /**
     * Send readiness reminders to the people who configure question banks in the given courses.
     *
     * @param \context_coursecat $catcontext
     * @param int[] $courseids courses (must be below the category)
     * @param string $note optional text from the chair
     * @return int recipients
     */
    public static function send_reminders(\context_coursecat $catcontext, array $courseids, string $note): int {
        global $USER;
        $sent = [];
        foreach (array_unique(array_map('intval', $courseids)) as $courseid) {
            $coursecontext = \context_course::instance($courseid, IGNORE_MISSING);
            if (!$coursecontext || !str_starts_with($coursecontext->path, $catcontext->path . '/')) {
                continue;
            }
            $course = get_course($courseid);
            $users = get_enrolled_users(
                $coursecontext,
                'moodle/course:manageactivities',
                0,
                'u.*',
                null,
                0,
                50,
                true
            );
            foreach ($users as $user) {
                if (isset($sent[$user->id . '/' . $courseid])) {
                    continue;
                }
                $a = (object)[
                    'course' => format_string($course->fullname, true, ['escape' => false]),
                    'sender' => fullname($USER),
                    'note' => $note,
                ];
                $message = new \core\message\message();
                $message->component = toolkit::COMPONENT;
                $message->name = 'readinessreminder';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $user;
                $message->subject = get_string('msgreminder_subject', toolkit::COMPONENT, $a);
                $message->fullmessage = get_string('msgreminder_body', toolkit::COMPONENT, $a);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = '';
                $message->smallmessage = $message->subject;
                $message->notification = 1;
                $message->courseid = $courseid;
                $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
                $message->contexturlname = format_string($course->shortname, true, ['escape' => false]);
                message_send($message);
                $sent[$user->id . '/' . $courseid] = true;
            }
        }
        readiness_reminder_sent::fire(['context' => $catcontext, 'other' => ['count' => count($sent)]]);
        return count($sent);
    }

    /**
     * Summary figures of one bank for the toolkit overview.
     *
     * @param \context $bankcontext
     * @return array
     */
    public static function bank_summary(\context $bankcontext): array {
        global $DB;
        $t = profile_manager::get_profile($bankcontext)->thresholds;
        $sql = "SELECT COUNT(1) AS total,
                       SUM(CASE WHEN qv.status = :ready THEN 1 ELSE 0 END) AS ready,
                       SUM(CASE WHEN qv.status = :draft THEN 1 ELSE 0 END) AS drafts,
                       SUM(CASE WHEN m.lintstatus = :lerr THEN 1 ELSE 0 END) AS linterrors,
                       SUM(CASE WHEN m.lintstatus = :lwarn THEN 1 ELSE 0 END) AS lintwarnings,
                       SUM(CASE WHEN m.lintstatus IS NULL OR m.lintstatus = 0 THEN 1 ELSE 0 END) AS unchecked,
                       SUM(CASE WHEN m.outcomecode IS NOT NULL THEN 1 ELSE 0 END) AS mapped,
                       SUM(CASE WHEN p.attemptcount > 0 AND (p.discriminationindex < :mindisc
                                OR p.facilityindex < :flow OR p.facilityindex > :fhigh) THEN 1 ELSE 0 END) AS triage,
                       SUM(CASE WHEN m.lastexposedtime > :cut THEN 1 ELSE 0 END) AS cooldown
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
             LEFT JOIN {qbank_academictoolkit_psychometrics} p ON p.questionbankentryid = qbe.id
                 WHERE qc.contextid = :contextid AND qv.status <> :hidden
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)";
        $row = $DB->get_record_sql($sql, [
            'ready' => 'ready', 'draft' => 'draft', 'hidden' => 'hidden',
            'lerr' => toolkit::LINT_ERROR, 'lwarn' => toolkit::LINT_WARNING,
            'mindisc' => $t['min_discrimination'], 'flow' => $t['facility_low'], 'fhigh' => $t['facility_high'],
            'cut' => time() - $t['cooldown_days'] * DAYSECS, 'contextid' => $bankcontext->id,
        ]);
        $result = [];
        foreach (['total', 'ready', 'drafts', 'linterrors', 'lintwarnings', 'unchecked', 'mapped', 'triage', 'cooldown'] as $key) {
            $result[$key] = (int)($row->$key ?? 0);
        }
        $result['locoverage'] = $result['total'] ? round(100 * $result['mapped'] / $result['total'], 1) : 0.0;
        $result['readiness'] = $result['total'] ? round(100 * max(0, $result['ready'] - $result['linterrors'])
            / $result['total'], 1) : 0.0;
        return $result;
    }
}
