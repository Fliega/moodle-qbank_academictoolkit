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

use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\psychometric_sync;
use qbank_academictoolkit\toolkit_test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\sync_psychometrics_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\semester_hygiene_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\lint_bank_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\psychometric_sync::class)]
/**
 * Scheduled and ad hoc tasks.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\task\sync_psychometrics_task
 * @covers     \qbank_academictoolkit\task\semester_hygiene_task
 * @covers     \qbank_academictoolkit\task\lint_bank_task
 * @covers     \qbank_academictoolkit\manager\psychometric_sync
 */
final class tasks_test extends \advanced_testcase {
    use toolkit_test_helper;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
    }

    /**
     * Insert a row as the quiz statistics report would.
     *
     * @param int $questionid
     * @param string $hash
     * @param int $s
     * @param float $facility fraction
     * @param float $discrimination percent
     * @param int $time
     */
    private function add_stats(int $questionid, string $hash, int $s, float $facility, float $discrimination, int $time): void {
        global $DB;
        $DB->insert_record('question_statistics', (object)[
            'hashcode' => $hash, 'timemodified' => $time, 'questionid' => $questionid, 'slot' => 1,
            'subquestion' => 0, 'variant' => null, 's' => $s, 'effectiveweight' => 100, 'negcovar' => 0,
            'discriminationindex' => $discrimination, 'discriminativeefficiency' => $discrimination,
            'sd' => 0.4, 'facility' => $facility, 'subquestions' => '', 'maxmark' => 1, 'positions' => '1',
            'randomguessscore' => 0.25,
        ]);
    }

    public function test_psychometric_sync(): void {
        global $DB;
        $q = $this->create_mc();
        $entry = $this->entry_of((int)$q->id);
        $old = time() - 1000;
        $this->add_stats((int)$q->id, 'quiz1', 10, 0.5, 30, $old);
        // A recalculation of the same quiz supersedes the older row.
        $this->add_stats((int)$q->id, 'quiz1', 20, 0.8, 40, $old + 10);
        $this->add_stats((int)$q->id, 'quiz2', 20, 0.6, 20, $old + 20);

        $sink = $this->redirectEvents();
        $this->expectOutputRegex('/Synchronised item statistics for 1 question bank entries/');
        (new sync_psychometrics_task())->execute();
        $events = $sink->get_events();
        $sink->close();

        $stats = $DB->get_record('qbank_academictoolkit_psychometrics', ['questionbankentryid' => $entry], '*', MUST_EXIST);
        $this->assertEquals(40, $stats->attemptcount);
        $this->assertEqualsWithDelta(70.0, (float)$stats->facilityindex, 0.01);
        $this->assertEqualsWithDelta(0.30, (float)$stats->discriminationindex, 0.0001);
        $synced = array_values(array_filter($events, fn($e) => $e instanceof \qbank_academictoolkit\event\psychometrics_synced));
        $this->assertCount(1, $synced);
        $this->assertSame(0, (int)$synced[0]->userid);

        // Nothing new: nothing to do.
        $this->assertSame(0, psychometric_sync::sync());
        $this->assertTrue(psychometric_sync::needs_triage($stats, ['min_discrimination' => 0.35] +
            \qbank_academictoolkit\manager\profile_manager::site_defaults()));
        $this->assertFalse(psychometric_sync::needs_triage($stats, ['min_discrimination' => 0.1] +
            \qbank_academictoolkit\manager\profile_manager::site_defaults()));
    }

    public function test_term_label(): void {
        $this->assertSame('2026-spring', semester_hygiene_task::term_label(make_timestamp(2026, 3, 1)));
        $this->assertSame('2026-summer', semester_hygiene_task::term_label(make_timestamp(2026, 7, 1)));
        $this->assertSame('2026-fall', semester_hygiene_task::term_label(make_timestamp(2026, 11, 1)));
    }

    public function test_settings_of_deleted_course_are_removed(): void {
        global $DB;
        profile_manager::set_purpose($this->bankcontext, 'highstakes_exam');
        $other = $this->getDataGenerator()->create_module('qbank', ['course' => $this->getDataGenerator()->create_course()->id]);
        $othercontext = \context_module::instance($other->cmid);
        profile_manager::set_purpose($othercontext, 'highstakes_exam');
        delete_course($this->course, false);

        $this->expectOutputRegex('/Stamped exposure on 0 entries/');
        (new semester_hygiene_task())->execute();
        $left = $DB->get_fieldset_select('qbank_academictoolkit_bank_profile', 'contextid', '1 = 1');
        $this->assertEquals([$othercontext->id], $left);
    }

    public function test_semester_hygiene(): void {
        global $DB;
        $q = $this->create_mc();
        $closed = time() - DAYSECS;
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'timeclose' => $closed]);
        quiz_add_quiz_question($q->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $quizgen = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        // Attempt while the quiz is still open.
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        // The generator runs as the admin, who previews; the hygiene pass only counts real attempts.
        $DB->set_field('quiz_attempts', 'preview', 0, ['id' => $attempt->id]);

        set_config('max_exposure', 0, 'qbank_academictoolkit');
        \qbank_academictoolkit\manager\profile_manager::purge_all();
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/Stamped exposure on 1 entries/');
        (new semester_hygiene_task())->execute();
        $messages = $sink->get_messages();
        $sink->close();

        $meta = entry_meta::get($this->entry_of((int)$q->id));
        $this->assertSame(1, (int)$meta->exposurecount);
        $this->assertSame($closed, (int)$meta->lastexposedtime);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $q->id);
        $this->assertContains('used-' . semester_hygiene_task::term_label($closed), array_values($tags));
        $this->assertCount(1, $messages);
        $this->assertSame('itemflagged', $messages[0]->eventtype);
    }

    public function test_lint_bank_task(): void {
        global $DB;
        $q = $this->create_mc(['questiontext' => ['text' => '<img src="x.png">', 'format' => FORMAT_HTML]]);
        $DB->delete_records('qbank_academictoolkit_entry_meta');
        $task = new lint_bank_task();
        $task->set_custom_data(['contextid' => $this->bankcontext->id]);
        $this->expectOutputRegex('/Linted 1 questions/');
        $task->execute();
        $meta = entry_meta::get($this->entry_of((int)$q->id));
        $this->assertSame(\qbank_academictoolkit\local\toolkit::LINT_ERROR, (int)$meta->lintstatus);
    }
}
