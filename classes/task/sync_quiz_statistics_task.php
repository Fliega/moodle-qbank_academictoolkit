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

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\psychometric_sync;

/**
 * Ad hoc refresh of item statistics for the questions of one quiz after attempts were submitted.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_quiz_statistics_task extends \core\task\adhoc_task {
    /**
     * Queue the refresh once per quiz, an hour from now, so core's own statistics recalculation runs first.
     *
     * @param int $quizid
     */
    public static function queue(int $quizid): void {
        $task = new self();
        $task->set_custom_data(['quizid' => $quizid]);
        $task->set_next_run_time(time() + HOURSECS);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Run the refresh.
     */
    public function execute() {
        global $DB;
        if (!toolkit::is_enabled()) {
            return;
        }
        $quizid = (int)($this->get_custom_data()->quizid ?? 0);
        $entryids = $DB->get_fieldset_sql(
            "SELECT DISTINCT qr.questionbankentryid
                                             FROM {question_references} qr
                                             JOIN {quiz_slots} qs ON qs.id = qr.itemid
                                            WHERE qr.component = 'mod_quiz' AND qr.questionarea = 'slot' AND qs.quizid = ?",
            [$quizid]
        );
        $count = psychometric_sync::recompute(array_map('intval', $entryids));
        mtrace("Refreshed item statistics of {$count} entries used by quiz {$quizid}.");
    }
}
