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

namespace qbank_academictoolkit\columns;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\usage_radar;

/**
 * Quiz usage count and the live exam shield.
 *
 * Counts for the whole page come from one grouped query (cached for a minute).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage_radar_column extends toolkit_column_base {
    #[\Override]
    protected function get_feature(): string {
        return 'usage';
    }

    #[\Override]
    public function get_name() {
        return 'qbatusage';
    }

    #[\Override]
    public function get_title() {
        return get_string('colusage', 'qbank_academictoolkit');
    }

    #[\Override]
    public function load_additional_data(array $questions) {
        $first = reset($questions);
        if (!$first || isset($first->qbatusage)) {
            return;
        }
        $counts = usage_radar::counts(array_map(fn($q) => (int)$q->questionbankentryid, $questions));
        foreach ($questions as $question) {
            $question->qbatusage = $counts[(int)$question->questionbankentryid] ?? ['quizzes' => 0, 'live' => 0];
        }
    }

    #[\Override]
    protected function display_content($question, $rowclasses): void {
        $usage = $question->qbatusage ?? ['quizzes' => 0, 'live' => 0];
        echo $this->render('usage_badge', [
            'questionid' => (int)$question->id,
            'entryid' => (int)$question->questionbankentryid,
            'quizzes' => $usage['quizzes'],
            'usagelabel' => toolkit::usage_label((int)$usage['quizzes']),
            'used' => $usage['quizzes'] > 0,
            'live' => $usage['live'] > 0,
            'livetitle' => toolkit::count_string('liveexamtitle', (int)$usage['live']),
        ]);
    }
}
