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

use qbank_academictoolkit\event\psychometrics_synced;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\psychometric_sync;

/**
 * Hourly aggregation of item statistics into the toolkit table.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_psychometrics_task extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksyncpsychometrics', 'qbank_academictoolkit');
    }

    /**
     * Run the synchronisation.
     */
    public function execute() {
        if (!toolkit::is_enabled()) {
            mtrace('Academic Toolkit is disabled, nothing to do.');
            return;
        }
        $start = microtime(true);
        $count = psychometric_sync::sync();
        mtrace(sprintf('Synchronised item statistics for %d question bank entries in %.2f s.', $count, microtime(true) - $start));
        if ($count) {
            psychometrics_synced::fire(toolkit::automatic_event_data(['updated' => $count]));
        }
    }
}
