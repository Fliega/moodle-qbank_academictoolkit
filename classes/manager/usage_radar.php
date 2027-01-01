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

use qbank_academictoolkit\local\toolkit;

/**
 * Where a question is used and whether students are sitting an exam with it right now.
 *
 * Covers questions placed directly in quiz slots. Random slots draw from filters, not
 * from fixed entries, so they are not attributed to individual questions here.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage_radar {
    /**
     * Quiz and live attempt counts for many entries, cached for a minute.
     *
     * @param int[] $entryids
     * @return array entryid => ['quizzes' => int, 'live' => int]
     */
    public static function counts(array $entryids): array {
        global $DB;
        $entryids = array_values(array_unique(array_map('intval', $entryids)));
        if (!$entryids) {
            return [];
        }
        $cache = \cache::make(toolkit::COMPONENT, 'usage');
        $result = [];
        $missing = [];
        foreach ($cache->get_many($entryids) as $id => $value) {
            if ($value === false) {
                $missing[] = $id;
            } else {
                $result[$id] = $value;
            }
        }
        if ($missing) {
            $fresh = [];
            foreach (array_chunk($missing, 1000) as $chunk) {
                [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
                $sql = "SELECT qr.questionbankentryid,
                               COUNT(DISTINCT qs.quizid) AS quizzes,
                               COUNT(DISTINCT qa.id) AS live
                          FROM {question_references} qr
                          JOIN {quiz_slots} qs ON qs.id = qr.itemid
                     LEFT JOIN {quiz_attempts} qa ON qa.quiz = qs.quizid AND qa.state = :inprogress AND qa.preview = 0
                         WHERE qr.component = :component AND qr.questionarea = :area
                           AND qr.questionbankentryid $insql
                      GROUP BY qr.questionbankentryid";
                $params += ['inprogress' => 'inprogress', 'component' => 'mod_quiz', 'area' => 'slot'];
                foreach ($DB->get_records_sql($sql, $params) as $row) {
                    $fresh[(int)$row->questionbankentryid] = ['quizzes' => (int)$row->quizzes, 'live' => (int)$row->live];
                }
            }
            foreach ($missing as $id) {
                $fresh[$id] ??= ['quizzes' => 0, 'live' => 0];
            }
            $cache->set_many($fresh);
            $result += $fresh;
        }
        return $result;
    }

    /**
     * Quizzes that use an entry, with exam window and open attempts.
     *
     * Only quizzes that the current user can open at this moment are named; others are counted.
     *
     * @param int $entryid
     * @return array ['quizzes' => list, 'hidden' => int]
     */
    public static function details(int $entryid): array {
        global $DB;
        $sql = "SELECT DISTINCT q.id, q.name, q.course, q.timeopen, q.timeclose, c.shortname,
                       (SELECT COUNT(1) FROM {quiz_attempts} qa
                         WHERE qa.quiz = q.id AND qa.state = :inprogress AND qa.preview = 0) AS live
                  FROM {question_references} qr
                  JOIN {quiz_slots} qs ON qs.id = qr.itemid
                  JOIN {quiz} q ON q.id = qs.quizid
                  JOIN {course} c ON c.id = q.course
                 WHERE qr.component = :component AND qr.questionarea = :area AND qr.questionbankentryid = :entryid
              ORDER BY q.timeopen DESC, q.id DESC";
        $rows = $DB->get_records_sql($sql, ['inprogress' => 'inprogress', 'component' => 'mod_quiz', 'area' => 'slot',
            'entryid' => $entryid], 0, 200);
        $quizzes = [];
        $hidden = 0;
        $courses = [];
        foreach ($rows as $row) {
            $courses[$row->course] ??= can_access_course(get_course($row->course), null, '', true);
            $cm = $courses[$row->course] ? (get_fast_modinfo($row->course)->instances['quiz'][$row->id] ?? null) : null;
            if (!$cm || !$cm->uservisible || !has_capability('mod/quiz:view', $cm->context)) {
                $hidden++;
                continue;
            }
            $quizzes[] = [
                'cmid' => (int)$cm->id,
                'name' => format_string(
                    $row->name,
                    true,
                    ['context' => $cm->context, 'escape' => false]
                ),
                'course' => format_string($row->shortname, true, ['escape' => false]),
                'timeopen' => (int)$row->timeopen,
                'timeclose' => (int)$row->timeclose,
                'live' => (int)$row->live,
                'url' => (new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false),
            ];
        }
        return ['quizzes' => $quizzes, 'hidden' => $hidden];
    }

    /**
     * Forget cached counts for some entries, or for all when null.
     *
     * @param int[]|null $entryids
     */
    public static function purge(?array $entryids = null): void {
        $cache = \cache::make(toolkit::COMPONENT, 'usage');
        if ($entryids === null) {
            $cache->purge();
        } else if ($entryids) {
            $cache->delete_many(array_map('intval', $entryids));
        }
    }
}
