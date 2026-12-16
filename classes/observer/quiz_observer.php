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
use qbank_academictoolkit\manager\usage_radar;
use qbank_academictoolkit\task\sync_quiz_statistics_task;

/**
 * Reacts to quiz events: usage cache invalidation and statistics refresh.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_observer {
    /**
     * Attempt submitted: refresh the quiz items' statistics later.
     *
     * @param \mod_quiz\event\attempt_submitted $event
     */
    public static function attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        if (!toolkit::is_enabled()) {
            return;
        }
        $quizid = (int)($event->other['quizid'] ?? 0);
        if ($quizid) {
            sync_quiz_statistics_task::queue($quizid);
        }
        self::purge_quiz($quizid);
    }

    /**
     * Slots changed or an attempt started: counts and live shields are stale.
     *
     * @param \core\event\base $event
     */
    public static function slots_changed(\core\event\base $event): void {
        if (!toolkit::is_enabled()) {
            return;
        }
        self::purge_quiz((int)($event->other['quizid'] ?? 0));
    }

    /**
     * Drop cached usage of the entries in a quiz.
     *
     * @param int $quizid
     */
    protected static function purge_quiz(int $quizid): void {
        global $DB;
        if (!$quizid) {
            usage_radar::purge();
            return;
        }
        $entryids = $DB->get_fieldset_sql(
            "SELECT DISTINCT qr.questionbankentryid
                                             FROM {question_references} qr
                                             JOIN {quiz_slots} qs ON qs.id = qr.itemid
                                            WHERE qr.component = 'mod_quiz' AND qr.questionarea = 'slot' AND qs.quizid = ?",
            [$quizid]
        );
        usage_radar::purge(array_map('intval', $entryids));
    }
}
