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

namespace qbank_academictoolkit;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\blueprint_assembler;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\policy_manager;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;
use qbank_academictoolkit\task\lint_bank_task;
use qbank_academictoolkit\task\semester_hygiene_task;
use qbank_academictoolkit\task\sync_quiz_statistics_task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/toolkit_test_helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\local\toolkit::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\blueprint_assembler::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\policy_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\profile_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\review_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\output\assembler_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\semester_hygiene_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\lint_bank_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\task\sync_quiz_statistics_task::class)]
/**
 * Second clicks, things that somebody else has deleted, runs that stop half way, and unusual texts.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\local\toolkit
 * @covers     \qbank_academictoolkit\manager\blueprint_assembler
 * @covers     \qbank_academictoolkit\manager\policy_manager
 * @covers     \qbank_academictoolkit\manager\profile_manager
 * @covers     \qbank_academictoolkit\manager\review_manager
 * @covers     \qbank_academictoolkit\output\assembler_page
 * @covers     \qbank_academictoolkit\task\semester_hygiene_task
 * @covers     \qbank_academictoolkit\task\lint_bank_task
 * @covers     \qbank_academictoolkit\task\sync_quiz_statistics_task
 */
final class mistakes_test extends \advanced_testcase {
    use toolkit_test_helper;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
    }

    /**
     * Names as people type them, and what is stored and shown.
     *
     * @return array
     */
    public static function names_provider(): array {
        return [
            'less than' => ['Effects with p<0.05 & more', 'Effects with p<0.05 & more'],
            'tags' => [' <b>Final</b> <script>alert(1)</script>exam ', 'Final alert(1)exam'],
            'comparison at the end' => ['n<', 'n<'],
            'longer than the field' => [str_repeat('ä', 300), str_repeat('ä', 255)],
        ];
    }

    /**
     * Blueprints, rules and policies keep their names.
     *
     * @dataProvider names_provider
     * @param string $typed
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('names_provider')]
    public function test_names(string $typed, string $expected): void {
        global $PAGE;
        [$rules] = blueprint_assembler::clean_rules([['count' => 1, 'label' => $typed]], $this->bankcontext);
        $this->assertSame(\core_text::substr($expected, 0, 100), $rules[0]['label']);
        $id = blueprint_assembler::save($this->bankcontext, 0, $typed, $rules);
        $this->assertSame($expected, blueprint_assembler::get_blueprints($this->bankcontext)[$id]->name);
        $PAGE->set_course($this->course);
        $page = output\assembler_page::export($this->bankcontext, (int)$this->qbank->cmid, new \moodle_url('/'));
        $this->assertSame($expected, $page['blueprints'][0]['name']);

        $id = policy_manager::save_policy((object)['name' => $typed]);
        $this->assertSame($expected, policy_manager::get_policies()[$id]->name);
        $this->expectExceptionMessage('already exists');
        policy_manager::save_policy((object)['name' => $typed]);
    }

    public function test_second_click_on_delete(): void {
        $id = $this->toolkit_generator()->create_blueprint(['contextid' => $this->bankcontext->id, 'name' => 'Final']);
        $sink = $this->redirectEvents();
        blueprint_assembler::delete($this->bankcontext, $id);
        blueprint_assembler::delete($this->bankcontext, $id);
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\blueprint_deleted));

        $id = $this->toolkit_generator()->create_policy(['name' => 'Medicine']);
        $sink->clear();
        policy_manager::delete_policy($id);
        policy_manager::delete_policy($id);
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\policy_deleted));
    }

    public function test_blueprint_of_another_bank(): void {
        $other = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $othercontext = \context_module::instance($other->cmid);
        $id = $this->toolkit_generator()->create_blueprint(['contextid' => $othercontext->id, 'name' => 'Theirs']);
        foreach (['delete', 'save'] as $action) {
            try {
                if ($action === 'delete') {
                    blueprint_assembler::delete($this->bankcontext, $id);
                } else {
                    blueprint_assembler::save($this->bankcontext, $id, 'Mine', []);
                }
                $this->fail("$action reached the blueprint of another bank");
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['errorblueprintbank', 'invalidrecord']);
            }
        }
        $this->assertSame('Theirs', blueprint_assembler::get_blueprints($othercontext)[$id]->name);
    }

    /**
     * One administrator edits a policy while another one deletes it. What was typed is not lost.
     */
    public function test_policy_deleted_while_it_is_edited(): void {
        $id = $this->toolkit_generator()->create_policy(['name' => 'Medicine']);
        policy_manager::delete_policy($id);
        $new = policy_manager::save_policy((object)['id' => $id, 'name' => 'Medicine 2027', 'cooldown_days' => 400]);
        $policies = policy_manager::get_policies();
        $this->assertSame([$new], array_keys($policies));
        $this->assertSame(400, $policies[$new]->config['cooldown_days']);
    }

    /**
     * Thresholds and the field that has a problem.
     *
     * @return array
     */
    public static function thresholds_provider(): array {
        return [
            'good' => [['min_discrimination' => 0.2, 'critical_discrimination' => 0, 'facility_low' => 30, 'facility_high' => 90,
                'cooldown_days' => 180, 'max_exposure' => 3, 'lo_target' => 5], []],
            'a percentage as index' => [['min_discrimination' => 20], ['min_discrimination']],
            'a negative time' => [['cooldown_days' => -1], ['cooldown_days']],
            'more than 100 percent' => [['facility_low' => 20, 'facility_high' => 900], ['facility_high']],
            'limits in the wrong order' => [['facility_low' => 90, 'facility_high' => 30, 'min_discrimination' => 0,
                'critical_discrimination' => 0.2], ['facility_high', 'critical_discrimination']],
        ];
    }

    /**
     * A policy accepts only what the settings of a bank accept.
     *
     * @dataProvider thresholds_provider
     * @param array $values
     * @param array $fields
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('thresholds_provider')]
    public function test_thresholds(array $values, array $fields): void {
        $this->assertSame($fields, array_keys(profile_manager::threshold_errors($values)));
        $policy = new form\policy_form();
        $this->assertSame($fields, array_keys($policy->validation(['name' => 'Medicine'] + $values, [])));
        $bank = new form\bank_settings_form(null, ['locked' => false, 'policyname' => null, 'canlock' => false]);
        $this->assertSame($fields, array_keys($bank->validation($values, [])));
    }

    /**
     * Moodle hides a deleted question that a quiz still uses. A review must not bring it back.
     */
    public function test_deleted_question_is_not_reviewed(): void {
        global $DB;
        $q = $this->create_mc();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        quiz_add_quiz_question($q->id, $quiz);
        question_delete_question($q->id);
        $this->assertSame('hidden', $DB->get_field('question_versions', 'status', ['questionid' => $q->id]));
        foreach (['approve', 'return_to_author'] as $decision) {
            try {
                review_manager::$decision((int)$q->id, 'Fine');
                $this->fail('Reviewed a deleted question');
            } catch (\moodle_exception $e) {
                $this->assertSame('errorquestiondeleted', $e->errorcode);
            }
        }
        $this->assertSame('hidden', $DB->get_field('question_versions', 'status', ['questionid' => $q->id]));
        $this->assertSame(0, $DB->count_records('qbank_academictoolkit_review'));
    }

    public function test_length_of_a_review_comment(): void {
        global $DB;
        $q = $this->create_mc(['status' => 'draft']);
        review_manager::return_to_author((int)$q->id, str_repeat('ü', review_manager::MAX_COMMENT));
        $this->assertSame(1, $DB->count_records('qbank_academictoolkit_review'));
        $this->expectExceptionMessage('at most 5000 characters');
        review_manager::return_to_author((int)$q->id, str_repeat('x', review_manager::MAX_COMMENT + 1));
    }

    /**
     * The weekly task stops while it sends the messages. The next run counts no exam twice and sends them.
     */
    public function test_hygiene_after_a_failed_run(): void {
        global $DB;
        $q = $this->create_mc();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'timeclose' => time() - DAYSECS]);
        quiz_add_quiz_question($q->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $attempt = $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $student->id);
        $DB->set_field('quiz_attempts', 'preview', 0, ['id' => $attempt->id]);
        set_config('max_exposure', 0, 'qbank_academictoolkit');
        profile_manager::purge_all();

        $broken = new class extends semester_hygiene_task {
            #[\Override]
            protected function flag_items(int $since): int {
                throw new \coding_exception('No mail server');
            }
        };
        try {
            $broken->execute();
            $this->fail('The run has to fail');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('No mail server', $e->getMessage());
        }
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/Stamped exposure on 0 entries, flagged 1 entries/');
        (new semester_hygiene_task())->execute();
        $this->assertSame(1, entry_meta::get($this->entry_of((int)$q->id))->exposurecount);
        $this->assertSame(['1 of your questions needs a look'], array_column($sink->get_messages(), 'subject'));

        // And a third run says nothing again.
        $DB->set_field('qbank_academictoolkit_entry_meta', 'timemodified', time() - HOURSECS);
        $sink->clear();
        (new semester_hygiene_task())->execute();
        $this->assertSame([], $sink->get_messages());
    }

    /**
     * Queued tasks for a course or a quiz that is deleted before they run.
     */
    public function test_queued_tasks_without_their_course(): void {
        $this->create_mc();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        lint_bank_task::queue((int)$this->bankcontext->id);
        sync_quiz_statistics_task::queue((int)$quiz->id);
        delete_course($this->course, false);
        $this->expectOutputRegex('/Refreshed item statistics of 0 entries.*Linted 0 questions|Linted 0 .*of 0 entries/s');
        $ran = 0;
        foreach ([lint_bank_task::class, sync_quiz_statistics_task::class] as $class) {
            foreach (\core\task\manager::get_adhoc_tasks('\\' . $class) as $task) {
                $task->execute();
                $ran++;
            }
        }
        $this->assertGreaterThanOrEqual(2, $ran);
    }
}
