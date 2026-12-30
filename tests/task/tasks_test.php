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

    /**
     * What learners typed is not stored. Only answers of the question keep their own figure.
     */
    public function test_typed_responses_are_not_stored(): void {
        global $DB;
        $q = $this->question_generator()->create_question('shortanswer', 'frogtoad', ['category' => $this->category->id]);
        $new = $this->question_generator()->update_question($q, null, ['answer' => ['Newt', 'toad', '*']]);
        $entry = $this->entry_of((int)$q->id);
        $this->add_stats((int)$q->id, 'quiz1', 10, 0.5, 30, time() - 10);
        $analysisid = $DB->insert_record('question_response_analysis', (object)['hashcode' => 'quiz1', 'whichtries' => 'lasttry',
            'timemodified' => time() - 10, 'questionid' => $q->id, 'variant' => null, 'subqid' => 1, 'aid' => 0,
            'response' => 'Frog', 'credit' => 1]);
        $typed = ['Frog' => 3, 'frog' => 1, 'newt' => 1, 'Ann Tag, 0791234567' => 3, 'my cat' => 2];
        foreach ($typed as $response => $count) {
            $row = $DB->get_record('question_response_analysis', ['id' => $analysisid], '*', MUST_EXIST);
            $row->response = $response;
            $DB->insert_record('question_response_count', (object)['analysisid' => $DB->insert_record(
                'question_response_analysis',
                $row
            ), 'try' => 1, 'rcount' => $count]);
        }
        $this->assertNotEquals($q->id, $new->id);

        psychometric_sync::recompute([$entry]);
        $json = $DB->get_field('qbank_academictoolkit_psychometrics', 'distractorjson', ['questionbankentryid' => $entry]);
        $this->assertStringNotContainsStringIgnoringCase('ann', $json);
        $this->assertStringNotContainsString('cat', $json);
        $counts = json_decode($json, true);
        $this->assertEquals(['frog' => ['count' => 4, 'pct' => 40], 'newt' => ['count' => 1, 'pct' => 10],
            psychometric_sync::OTHER => ['count' => 5, 'pct' => 50]], $counts);

        // The figures of the answers are those that the stored texts gave.
        $answers = \question_bank::load_question_data($q->id)->options->answers;
        $figures = array_column(psychometric_sync::answer_figures($counts, $answers), 'pct');
        $this->assertEquals([40, null, null], $figures);
    }

    /**
     * Selection rates cover the last try of those who answered, also when Moodle has stored all tries only.
     *
     * @dataProvider stored_tries_provider
     * @param array $stored rows as [which tries, class of the answer, response, try, count]
     * @param array|null $expected percentage of "One" and "Two"
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('stored_tries_provider')]
    public function test_stored_tries(array $stored, ?array $expected): void {
        global $DB;
        $q = $this->create_mc();
        $entry = $this->entry_of((int)$q->id);
        $this->add_stats((int)$q->id, 'quiz1', 10, 0.5, 30, time() - HOURSECS);
        psychometric_sync::sync();
        set_config('lastpsychosync', time() - 60, 'qbank_academictoolkit');
        foreach ($stored as [$whichtries, $aid, $response, $try, $count]) {
            $id = $DB->insert_record('question_response_analysis', (object)['hashcode' => 'quiz1', 'whichtries' => $whichtries,
                'timemodified' => time() - 10, 'questionid' => $q->id, 'variant' => 1, 'subqid' => $q->id, 'aid' => $aid,
                'response' => $response, 'credit' => 0]);
            $DB->insert_record('question_response_count', (object)['analysisid' => $id, 'try' => $try, 'rcount' => $count]);
        }
        // Responses alone are a reason to calculate the question again: the report stores them later than the rest.
        $this->assertSame(1, psychometric_sync::sync());
        $json = $DB->get_field('qbank_academictoolkit_psychometrics', 'distractorjson', ['questionbankentryid' => $entry]);
        $counts = json_decode((string)$json, true);
        $this->assertEquals($expected, $counts === null ? null : [$counts['one']['pct'], $counts['two']['pct']]);
    }

    /**
     * What the report (last try) and the task (all tries) of Moodle store.
     *
     * @return array[]
     */
    public static function stored_tries_provider(): array {
        $last = [['lasttry', '1', 'One', 0, 6], ['lasttry', '2', 'Two', 0, 2], ['lasttry', null, '[No response]', 0, 2]];
        $once = [['alltries', '1', 'One', 1, 6], ['alltries', '2', 'Two', 1, 2]];
        $twice = [['alltries', '1', 'One', 1, 2], ['alltries', '1', 'One', 2, 4], ['alltries', '2', 'Two', 1, 6]];
        return [
            'report' => [$last, [75, 25]],
            'task, one try' => [$once, [75, 25]],
            'task, two tries' => [$twice, null],
            'both, one try' => [[...$once, ...$last], [75, 25]],
            'both, two tries' => [[...$twice, ...$last], [75, 25]],
        ];
    }

    /**
     * The update removes what earlier versions have stored, and keeps the figures of the answers.
     */
    public function test_forget_typed_responses(): void {
        global $DB;
        $html = fn(string $text): array => ['text' => s($text), 'format' => FORMAT_HTML];
        $q = $this->create_mc(['answer' => [$html('Three'), $html('p<0.05'), $html('12'), $html('A & B')]]);
        $entry = fn(string $label, int $count): array => ['label' => $label, 'count' => $count, 'pct' => $count];
        $stored = ['three' => $entry('Three', 40), 'p' => $entry('p<0.05', 20), '12' => $entry('12', 10),
            'ann tag' => $entry('Ann Tag', 20), 'ann' => $entry('Ann', 10)];
        $this->toolkit_generator()->set_psychometrics((int)$q->id, ['distractorjson' => json_encode($stored)]);
        $empty = $this->create_mc();
        $this->toolkit_generator()->set_psychometrics((int)$empty->id, []);
        $answers = \question_bank::load_question_data($q->id)->options->answers;
        $before = psychometric_sync::answer_figures($stored, $answers);

        $read = fn($question) => $DB->get_field(
            'qbank_academictoolkit_psychometrics',
            'distractorjson',
            ['questionbankentryid' => $this->entry_of((int)$question->id)]
        );
        // The second run changes nothing.
        for ($run = 1; $run <= 2; $run++) {
            psychometric_sync::forget_typed_responses();
            $this->assertStringNotContainsStringIgnoringCase('ann', $read($q));
            $clean = json_decode($read($q), true);
            $this->assertEquals(['count' => 30, 'pct' => 30], $clean[psychometric_sync::OTHER]);
            $this->assertEquals($before, psychometric_sync::answer_figures($clean, $answers));
            $this->assertNull($read($empty));
        }
    }

    /**
     * Authors who have lost the bank get no names of questions, and a message holds only questions of banks that are left.
     */
    public function test_flagged_items_only_for_people_of_the_bank(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $author = $dg->create_and_enrol($this->course, 'editingteacher');
        $left = $dg->create_user();
        $hidden = $dg->create_course(['visible' => 0]);
        $dg->enrol_user($author->id, $hidden->id, 'student');
        $otherbank = \context_module::instance($dg->create_module('qbank', ['course' => $hidden->id])->cmid);
        $othercategory = $this->question_generator()->create_question_category(['contextid' => $otherbank->id]);
        $questions = [
            $this->create_mc(['name' => 'Seen']),
            $this->question_generator()->create_question('multichoice', null, ['name' => 'Lost', 'category' => $othercategory->id]),
            $this->create_mc(['name' => 'Gone']),
        ];
        foreach ($questions as $i => $q) {
            $DB->set_field('question', 'createdby', $i === 2 ? $left->id : $author->id, ['id' => $q->id]);
            $this->toolkit_generator()->set_entry_meta((int)$q->id, ['exposurecount' => 9]);
        }
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/flagged 3 entries/');
        (new semester_hygiene_task())->execute();
        $messages = $sink->get_messages();
        $this->assertSame([(string)$author->id], array_column($messages, 'useridto'));
        $this->assertStringContainsString('Seen', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('Lost', $messages[0]->fullmessage);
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
