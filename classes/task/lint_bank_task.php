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
use qbank_academictoolkit\manager\linter_engine;

/**
 * Ad hoc lint run over the latest versions of every question in a bank.
 *
 * Queued after install, after a purpose change and from the bank settings page.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lint_bank_task extends \core\task\adhoc_task {
    /**
     * Queue a run for a bank context (0 for every bank), once.
     *
     * @param int $contextid
     */
    public static function queue(int $contextid): void {
        $task = new self();
        $task->set_custom_data(['contextid' => $contextid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Lint the bank.
     */
    public function execute() {
        global $DB;
        if (!toolkit::is_enabled()) {
            return;
        }
        $contextid = (int)($this->get_custom_data()->contextid ?? 0);
        $params = [];
        $where = '';
        if ($contextid) {
            $where = 'AND qc.contextid = :contextid';
            $params['contextid'] = $contextid;
        }
        $sql = "SELECT qv.questionid
                  FROM {question_versions} qv
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
                       $where";
        $count = 0;
        $failed = 0;
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            try {
                linter_engine::lint_and_store((int)$row->questionid);
                $count++;
            } catch (\Throwable $e) {
                // A broken question of another type must not stop the run; report and go on.
                $failed++;
                mtrace("Could not lint question {$row->questionid}: " . $e->getMessage());
            }
        }
        $rs->close();
        mtrace("Linted {$count} questions" . ($contextid ? " in context {$contextid}" : '') . ", {$failed} failed.");
    }
}
