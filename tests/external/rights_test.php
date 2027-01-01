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

namespace qbank_academictoolkit\external;

use core_external\external_api;
use qbank_academictoolkit\manager\blueprint_assembler;
use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\usage_radar;
use qbank_academictoolkit\toolkit_test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_lint_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_pool_depth::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_usage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_xray::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\question_helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\quickfix_alt_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\review_item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\set_bank_purpose::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\set_classification::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\usage_radar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\coverage_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\blueprint_assembler::class)]
/**
 * Who gets what from the web services: other courses, changed ids, and rights that were taken away.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\external\get_lint_report
 * @covers     \qbank_academictoolkit\external\get_pool_depth
 * @covers     \qbank_academictoolkit\external\get_usage
 * @covers     \qbank_academictoolkit\external\get_xray
 * @covers     \qbank_academictoolkit\external\question_helper
 * @covers     \qbank_academictoolkit\external\quickfix_alt_text
 * @covers     \qbank_academictoolkit\external\review_item
 * @covers     \qbank_academictoolkit\external\set_bank_purpose
 * @covers     \qbank_academictoolkit\external\set_classification
 * @covers     \qbank_academictoolkit\manager\usage_radar
 * @covers     \qbank_academictoolkit\manager\coverage_manager
 * @covers     \qbank_academictoolkit\manager\blueprint_assembler
 */
final class rights_test extends \advanced_testcase {
    use toolkit_test_helper;

    /** @var \stdClass Draft question of the bank, with an image that has no alternative text. */
    private \stdClass $question;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $this->question = $this->create_mc(['status' => 'draft', 'name' => 'Standard error',
            'questiontext' => ['text' => '<p><img src="chart.png"></p>', 'format' => FORMAT_HTML]]);
    }

    /**
     * Calls a web service as the browser does.
     *
     * @param string $name
     * @param array $args
     * @return array
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('qbank_academictoolkit_' . $name, $args, true);
    }

    /**
     * Every web service, the right it needs beside the access to the bank, and its arguments for question 0 and context 0.
     *
     * @return array
     */
    public static function services_provider(): array {
        return [
            'set_bank_purpose' => ['set_bank_purpose', 'qbank/academictoolkit:configurebank',
                ['contextid' => 0, 'purpose' => 'highstakes_exam']],
            'get_pool_depth' => ['get_pool_depth', 'qbank/academictoolkit:manageblueprints',
                ['contextid' => 0, 'rules' => '[{"count": 1}]']],
            'get_xray' => ['get_xray', 'qbank/academictoolkit:view', ['questionid' => 0]],
            'get_xray, question rights' => ['get_xray', 'moodle/question:viewall', ['questionid' => 0]],
            'get_lint_report' => ['get_lint_report', 'qbank/academictoolkit:view', ['questionid' => 0]],
            'get_lint_report, question rights' => ['get_lint_report', 'moodle/question:viewall', ['questionid' => 0]],
            'get_usage' => ['get_usage', 'moodle/question:viewall', ['questionid' => 0]],
            'review_item' => ['review_item', 'qbank/academictoolkit:approveitems', ['questionid' => 0, 'decision' => 'approve']],
            'quickfix_alt_text' => ['quickfix_alt_text', 'moodle/question:editall',
                ['questionid' => 0, 'index' => 0, 'alttext' => 'Bar chart']],
            'set_classification' => ['set_classification', 'moodle/question:editall', ['questionid' => 0, 'bloomlevel' => 3]],
        ];
    }

    /**
     * A teacher of the course may, the same teacher without one right may not, and a teacher of another course never.
     *
     * @dataProvider services_provider
     * @param string $name
     * @param string $capability
     * @param array $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('services_provider')]
    public function test_rights(string $name, string $capability, array $args): void {
        global $DB;
        foreach (['questionid' => $this->question->id, 'contextid' => $this->bankcontext->id] as $key => $value) {
            if (isset($args[$key])) {
                $args[$key] = (int)$value;
            }
        }
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $foreign = $this->getDataGenerator()->create_and_enrol($this->getDataGenerator()->create_course(), 'editingteacher');
        $before = [$DB->get_record('question', ['id' => $this->question->id]), $DB->get_records('question_versions'),
            $DB->get_records('qbank_academictoolkit_bank_profile'), $DB->get_records('qbank_academictoolkit_review')];

        $this->setUser($foreign);
        $this->assertTrue($this->call($name, $args)['error'], 'Teacher of another course');

        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability($capability, CAP_PROHIBIT, $role, $this->bankcontext->id, true);
        $this->setUser($teacher);
        $this->assertTrue($this->call($name, $args)['error'], 'Without ' . $capability);
        $this->assertEquals($before, [$DB->get_record('question', ['id' => $this->question->id]),
            $DB->get_records('question_versions'), $DB->get_records('qbank_academictoolkit_bank_profile'),
            $DB->get_records('qbank_academictoolkit_review')]);

        assign_capability($capability, CAP_ALLOW, $role, $this->bankcontext->id, true);
        $response = $this->call($name, $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
    }

    /**
     * The list of quizzes names only those that the person can open now. The others are a number.
     */
    public function test_usage_names_only_open_quizzes(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $teacher = $dg->create_and_enrol($this->course, 'editingteacher');
        $courses = ['open' => $this->course, 'left' => $dg->create_course(), 'learner' => $dg->create_course()];
        $dg->enrol_user($teacher->id, $courses['left']->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $dg->enrol_user($teacher->id, $courses['learner']->id, 'student');
        $names = ['open' => 'Midterm', 'left' => 'Resit of a former course', 'learner' => 'Secret exam'];
        foreach ($courses as $key => $course) {
            $quiz = $dg->create_module('quiz', ['course' => $course->id, 'name' => $names[$key], 'visible' => $key !== 'learner']);
            quiz_add_quiz_question($this->question->id, $quiz);
        }

        $this->setUser($teacher);
        $data = $this->call('get_usage', ['questionid' => $this->question->id])['data'];
        $this->assertSame(['Midterm'], array_column($data['quizzes'], 'name'));
        $this->assertSame(2, $data['hidden']);
        $this->assertSame('2 more quizzes that you cannot open.', $data['hiddenlabel']);

        // As soon as the quiz is shown, the learner could open it as well.
        $cm = $DB->get_field_sql("SELECT cm.id FROM {course_modules} cm JOIN {quiz} q ON q.id = cm.instance AND q.name = ?
                                    JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'", ['Secret exam']);
        set_coursemodule_visible($cm, 1);
        $data = $this->call('get_usage', ['questionid' => $this->question->id])['data'];
        $this->assertEqualsCanonicalizing(['Midterm', 'Secret exam'], array_column($data['quizzes'], 'name'));
        $this->assertSame('1 more quiz that you cannot open.', $data['hiddenlabel']);
    }

    /**
     * The report opens whatever the reviewer is called and has written.
     */
    public function test_names_with_signs_of_html(): void {
        global $DB;
        $reviewer = $this->getDataGenerator()->create_user();
        // As an enrolment system outside of Moodle may have written it.
        $reviewer->firstname = '<b>Ann</b>';
        $reviewer->lastname = 'O\'Neill & Co';
        $DB->update_record('user', $reviewer);
        $this->getDataGenerator()->enrol_user($reviewer->id, $this->course->id, 'editingteacher');
        $this->setUser($reviewer);
        $response = $this->call('review_item', ['questionid' => $this->question->id, 'decision' => 'return',
            'comment' => 'p<0.05 & <i>n</i>']);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
        $this->assertSame('<b>Ann</b> O\'Neill & Co', $response['data']['history'][0]['user']);
        $this->assertSame('p<0.05 & <i>n</i>', $response['data']['history'][0]['comment']);
    }

    /**
     * The teacher of a quiz who was suspended in its course keeps the role there, but adds no more questions.
     */
    public function test_assemble_only_where_the_person_may_enter(): void {
        global $DB;
        $dg = $this->getDataGenerator();
        $teacher = $dg->create_and_enrol($this->course, 'editingteacher');
        $former = $dg->create_course();
        $dg->enrol_user($teacher->id, $former->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->create_mc();
        $quiz = $dg->create_module('quiz', ['course' => $former->id]);
        $this->setUser($teacher);
        [$rules] = blueprint_assembler::clean_rules([['count' => 1, 'cooldown_days' => 0]], $this->bankcontext);
        try {
            blueprint_assembler::assemble($rules, $this->bankcontext, (int)$quiz->cmid);
            $this->fail('Questions added to a quiz of a course that the person cannot enter');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorquizaccess', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));

        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $teacher->id]);
        $this->assertSame(1, blueprint_assembler::assemble($rules, $this->bankcontext, (int)$quiz->cmid));
    }

    /**
     * Entries, questions and categories of another bank are left alone, also in a list with own ones.
     */
    public function test_ids_of_another_bank(): void {
        $other = $this->getDataGenerator()->create_module('qbank', ['course' => $this->getDataGenerator()->create_course()->id]);
        $category = $this->question_generator()->create_question_category(
            ['contextid' => \context_module::instance($other->cmid)->id]
        );
        $foreign = $this->question_generator()->create_question('multichoice', null, ['category' => $category->id]);
        $entries = [$this->entry_of((int)$this->question->id), $this->entry_of((int)$foreign->id)];

        $this->assertSame(1, coverage_manager::assign($this->bankcontext, $entries, 'LO-1', 2));
        $this->assertNull(entry_meta::get($entries[1])->outcomecode);
        $reviewer = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertSame(1, \qbank_academictoolkit\manager\review_manager::assign_reviewer(
            $entries,
            (int)$reviewer->id,
            $this->bankcontext
        ));
        $this->assertNull(entry_meta::get($entries[1])->revieweruserid);
        $this->assertSame(1, \qbank_academictoolkit\manager\review_manager::retire(
            [(int)$this->question->id, (int)$foreign->id],
            $this->bankcontext
        ));
        $this->assertEquals($category->id, \question_bank::load_question_data($foreign->id)->category);

        $data = $this->call('get_pool_depth', ['contextid' => $this->bankcontext->id,
            'rules' => json_encode([['count' => 1, 'categoryid' => (int)$category->id]])])['data'];
        $this->assertSame('categoryid', $data['errors'][0]['field']);
    }

    /**
     * A bank of a course that is hidden or was left is closed for its former teacher.
     */
    public function test_suspended_teacher(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertFalse($this->call('get_xray', ['questionid' => $this->question->id])['error']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $teacher->id]);
        $this->setUser($DB->get_record('user', ['id' => $teacher->id]));
        $this->assertTrue($this->call('get_xray', ['questionid' => $this->question->id])['error']);
        $this->assertTrue($this->call('set_bank_purpose', ['contextid' => $this->bankcontext->id,
            'purpose' => 'highstakes_exam'])['error']);
        $this->assertSame('general', profile_manager::get_profile($this->bankcontext)->purpose);
    }

    /**
     * Somebody sends far more rules than the form allows, or lists where texts belong.
     */
    public function test_limits_of_the_rules(): void {
        global $DB;
        $reads = $DB->perf_get_reads();
        $data = $this->call('get_pool_depth', ['contextid' => $this->bankcontext->id,
            'rules' => json_encode(array_fill(0, 2000, ['count' => 1, 'categoryid' => 5]))])['data'];
        $this->assertLessThan(300, $DB->perf_get_reads() - $reads);
        $this->assertCount(blueprint_assembler::MAX_RULES, $data['rules']);
        $this->assertSame('A blueprint can have at most 30 rules.', $data['errors'][0]['message']);

        $data = $this->call('get_pool_depth', ['contextid' => $this->bankcontext->id, 'rules' => json_encode([
            ['label' => ['x'], 'outcomecode' => ['y'], 'count' => [1], 'mark' => ['z'], 'bloomlevels' => [[1], 'a']], 'text', 7])]);
        $this->assertFalse($data['error'], json_encode($data['exception'] ?? ''));
        $this->assertSame([0, 0, 0], array_column($data['data']['rules'], 'requested'));
    }

    /**
     * The numbers of a question follow the last change of its quizzes, and hold no names.
     */
    public function test_cached_numbers_hold_no_names(): void {
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'name' => 'Secret exam']);
        quiz_add_quiz_question($this->question->id, $quiz);
        $entry = $this->entry_of((int)$this->question->id);
        $this->assertSame([$entry => ['quizzes' => 1, 'live' => 0]], usage_radar::counts([$entry]));
        $this->assertSame(['quizzes' => 1, 'live' => 0], \cache::make('qbank_academictoolkit', 'usage')->get($entry));
    }
}
