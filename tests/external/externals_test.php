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
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\toolkit_test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\set_bank_purpose::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_xray::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_lint_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\quickfix_alt_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\review_item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_usage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\get_pool_depth::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\question_helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\external\set_classification::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\output\assembler_page::class)]
/**
 * External functions, called the way the AJAX service calls them.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\external\set_bank_purpose
 * @covers     \qbank_academictoolkit\external\get_xray
 * @covers     \qbank_academictoolkit\external\get_lint_report
 * @covers     \qbank_academictoolkit\external\quickfix_alt_text
 * @covers     \qbank_academictoolkit\external\review_item
 * @covers     \qbank_academictoolkit\external\get_usage
 * @covers     \qbank_academictoolkit\external\get_pool_depth
 * @covers     \qbank_academictoolkit\external\question_helper
 * @covers     \qbank_academictoolkit\external\set_classification
 * @covers     \qbank_academictoolkit\output\assembler_page
 */
final class externals_test extends \advanced_testcase {
    use toolkit_test_helper;

    /**
     * Call an external function through the service layer and fail on exceptions.
     *
     * @param string $name
     * @param array $args
     * @return mixed
     */
    private function call(string $name, array $args) {
        $this->sesskey();
        $response = external_api::call_external_function($name, $args, true);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
    }

    /**
     * AJAX calls check the session key of the current user.
     */
    private function sesskey(): void {
        $_POST['sesskey'] = sesskey();
    }

    public function test_set_bank_purpose(): void {
        $data = $this->call(
            'qbank_academictoolkit_set_bank_purpose',
            ['contextid' => $this->bankcontext->id, 'purpose' => 'highstakes_exam']
        );
        $this->assertSame('highstakes_exam', $data['purpose']);
        $this->assertContains('psychometrics', $data['features']);
        $this->assertFalse($data['locked']);

        $this->sesskey();
        $response = external_api::call_external_function(
            'qbank_academictoolkit_set_bank_purpose',
            ['contextid' => $this->bankcontext->id, 'purpose' => 'nonsense'],
            true
        );
        $this->assertTrue($response['error']);
    }

    public function test_set_bank_purpose_requires_capability(): void {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($user);
        $this->sesskey();
        $response = external_api::call_external_function(
            'qbank_academictoolkit_set_bank_purpose',
            ['contextid' => $this->bankcontext->id, 'purpose' => 'general'],
            true
        );
        $this->assertTrue($response['error']);
    }

    public function test_get_xray(): void {
        $q = $this->create_mc();
        $data = $this->call('qbank_academictoolkit_get_xray', ['questionid' => $q->id]);
        $this->assertSame((int)$q->id, $data['questionid']);
        $this->assertTrue($data['hasanswers']);
        $this->assertCount(4, $data['answers']);
        $this->assertCount(1, array_filter($data['answers'], fn($a) => $a['correct']));
        $this->assertFalse($data['hasstats']);
    }

    public function test_lint_report_and_quickfix(): void {
        $q = $this->create_mc(['questiontext' => ['text' => '<p>Read the chart <img src="chart.png"></p>',
            'format' => FORMAT_HTML]]);
        $data = $this->call('qbank_academictoolkit_get_lint_report', ['questionid' => $q->id]);
        $codes = array_column($data['issues'], 'code');
        $this->assertContains('imgalt', $codes);
        $issue = $data['issues'][array_search('imgalt', $codes)];
        $this->assertSame('alttext', $issue['fix']);

        $data = $this->call(
            'qbank_academictoolkit_quickfix_alt_text',
            ['questionid' => $q->id, 'index' => $issue['index'], 'alttext' => 'Bar chart of grades']
        );
        $this->assertNotContains('imgalt', array_column($data['issues'], 'code'));
        global $DB;
        $this->assertStringContainsString(
            'alt="Bar chart of grades"',
            $DB->get_field('question', 'questiontext', ['id' => $q->id])
        );
    }

    public function test_review_item_partial_parameters(): void {
        $q = $this->create_mc(['status' => 'draft']);
        // Comment omitted: the default must apply, the decision must not shift.
        $data = $this->call('qbank_academictoolkit_review_item', ['questionid' => $q->id, 'decision' => 'approve']);
        $this->assertFalse($data['isdraft']);
        $this->assertCount(1, $data['history']);

        $this->sesskey();
        $response = external_api::call_external_function(
            'qbank_academictoolkit_review_item',
            ['questionid' => $q->id, 'decision' => 'return'],
            true
        );
        $this->assertTrue($response['error'], 'Returning without a comment must fail');

        $this->sesskey();
        $response = external_api::call_external_function(
            'qbank_academictoolkit_review_item',
            ['questionid' => $q->id, 'decision' => 'maybe', 'comment' => 'x'],
            true
        );
        $this->assertTrue($response['error']);
    }

    public function test_set_classification_partial_parameters(): void {
        $q = $this->create_mc();
        \qbank_academictoolkit\manager\profile_manager::save_bank_settings(
            $this->bankcontext,
            'outcome_accreditation',
            [],
            ['LO-1' => 'Describe the OSI model', 'LO-2' => 'Configure VLANs']
        );
        // Only the level: the outcome must stay untouched.
        $data = $this->call('qbank_academictoolkit_set_classification', ['questionid' => $q->id, 'bloomlevel' => 3]);
        $this->assertSame('', $data['outcomecode']);
        $this->assertTrue($data['blooms'][2]['selected']);
        $this->assertCount(2, $data['outcomes']);
        $this->assertTrue($data['canclassify']);

        // Only the outcome: the level must stay.
        $data = $this->call('qbank_academictoolkit_set_classification', ['questionid' => $q->id, 'outcomecode' => 'LO-2']);
        $this->assertSame('LO-2', $data['outcomecode']);
        $this->assertTrue($data['blooms'][2]['selected']);
        $meta = entry_meta::get($this->entry_of((int)$q->id));
        $this->assertSame(3, (int)$meta->bloomlevel);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $q->id);
        $this->assertContains('lo-2', array_map('strtolower', array_values($tags)));

        // Clear the level.
        $data = $this->call('qbank_academictoolkit_set_classification', ['questionid' => $q->id, 'bloomlevel' => 0]);
        $this->assertEmpty(array_filter(array_column($data['blooms'], 'selected')));

        $this->sesskey();
        $response = external_api::call_external_function(
            'qbank_academictoolkit_set_classification',
            ['questionid' => $q->id, 'bloomlevel' => 9],
            true
        );
        $this->assertTrue($response['error']);
    }

    public function test_report_statistics(): void {
        $q = $this->create_mc();
        $this->toolkit_generator()->set_psychometrics((int)$q->id, ['facilityindex' => 72, 'discriminationindex' => 0.41,
            'attemptcount' => 212]);
        $data = $this->call('qbank_academictoolkit_get_lint_report', ['questionid' => $q->id]);
        $this->assertTrue($data['hasstats']);
        $this->assertSame(212, $data['attempts']);
        $this->assertStringContainsString('72', $data['facility']);
        $this->assertSame(0, $data['quizzes']);
    }

    /**
     * Names, answers and comments with "&" and "<" reach the templates as plain text, which escape them once.
     */
    public function test_plain_text_with_html_signs(): void {
        global $DB, $PAGE;
        $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'name' => 'R&D']);
        $q = $this->create_mc(['name' => 'Salt & water', 'status' => 'draft', 'answer' => [
            ['text' => 'n&lt;30', 'format' => FORMAT_HTML], ['text' => 'A &amp; B', 'format' => FORMAT_HTML],
            ['text' => 'Three', 'format' => FORMAT_HTML], ['text' => 'Four', 'format' => FORMAT_HTML]]]);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'name' => 'Law & order']);
        quiz_add_quiz_question($q->id, $quiz);
        $this->toolkit_generator()->set_psychometrics((int)$q->id, ['attemptcount' => 40, 'facilityindex' => 50,
            'distractorjson' => json_encode(['three' => ['label' => 'Three', 'count' => 20, 'pct' => 50]])]);

        $data = $this->call('qbank_academictoolkit_get_lint_report', ['questionid' => $q->id]);
        $this->assertSame('Salt & water', $data['name']);
        $this->assertSame(['n<30', 'A & B', 'Three', 'Four'], array_column($data['options'], 'label'));
        $data = $this->call('qbank_academictoolkit_get_usage', ['questionid' => $q->id]);
        $this->assertSame('Law & order', $data['quizzes'][0]['name']);

        $comment = 'Say "n<30" & not <b>30</b>';
        $data = $this->call(
            'qbank_academictoolkit_review_item',
            ['questionid' => $q->id, 'decision' => 'return', 'comment' => $comment]
        );
        $this->assertSame($comment, $data['history'][0]['comment']);
        $this->assertSame($comment, $DB->get_field('qbank_academictoolkit_review', 'reviewcomment', []));

        $PAGE->set_course($this->course);
        $page = \qbank_academictoolkit\output\assembler_page::export(
            $this->bankcontext,
            (int)$this->qbank->cmid,
            new \moodle_url('/')
        );
        $this->assertContains('R&D', array_column($page['quizzes'], 'name'));
    }

    /**
     * Figures stored before texts such as "n<30" were compared in full are still found, but never shown for the wrong answer.
     */
    public function test_answer_figures_of_earlier_versions(): void {
        $html = fn(string $text): array => ['text' => s($text), 'format' => FORMAT_HTML];
        $q = $this->create_mc(['answer' => [$html('Three'), $html('p<0.05'), $html('n<30'), $html('n<50')]]);
        $stored = fn(string $label, int $pct): array => ['label' => $label, 'count' => $pct, 'pct' => $pct];
        $figures = function (array $distractors) use ($q): array {
            $this->toolkit_generator()->set_psychometrics((int)$q->id, ['attemptcount' => 100, 'facilityindex' => 50,
                'distractorjson' => json_encode($distractors)]);
            $xray = $this->call('qbank_academictoolkit_get_xray', ['questionid' => $q->id])['answers'];
            $report = $this->call('qbank_academictoolkit_get_lint_report', ['questionid' => $q->id])['options'];
            $this->assertSame(array_column($xray, 'dead'), array_column($report, 'dead'));
            return [array_map(fn($a) => $a['haspct'] ? $a['pct'] : null, $xray), array_column($xray, 'dead'),
                array_map(fn($o) => $o['haspct'] ? $o['pct'] : null, $report)];
        };

        // Earlier versions cut the text at the "<", so "n<30" and "n<50" share a key: nobody can tell them apart.
        [$xray, $dead, $report] = $figures(['three' => $stored('Three', 50), 'p' => $stored('p<0.05', 30),
            'n' => $stored('n<30', 20)]);
        $this->assertEquals([50, 30, null, null], $xray);
        $this->assertSame([false, false, false, false], $dead);
        $this->assertEquals([50, 30, null, null], $report);

        // Present figures: an answer that nobody chose is still marked.
        [$xray, $dead, $report] = $figures(['three' => $stored('Three', 50), 'n 30' => $stored('n<30', 50)]);
        $this->assertEquals([50, null, 50, null], $xray);
        $this->assertSame([false, true, false, true], $dead);
        $this->assertEquals([50, 0, 50, 0], $report);
    }

    public function test_get_usage(): void {
        $q = $this->create_mc();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'name' => 'Klausur Statistik']);
        quiz_add_quiz_question($q->id, $quiz);
        $data = $this->call('qbank_academictoolkit_get_usage', ['questionid' => $q->id]);
        $this->assertCount(1, $data['quizzes']);
        $this->assertSame('Klausur Statistik', $data['quizzes'][0]['name']);
        $this->assertSame(0, $data['hidden']);
    }

    public function test_get_pool_depth_partial_parameters(): void {
        $this->create_mc();
        $this->create_mc();
        // Without quizcmid.
        $data = $this->call('qbank_academictoolkit_get_pool_depth', ['contextid' => $this->bankcontext->id,
            'rules' => json_encode([['categoryid' => $this->category->id, 'count' => 1]])]);
        $this->assertSame([], $data['errors']);
        $this->assertSame(2, $data['rules'][0]['eligible']);
        $this->assertSame('healthy', $data['rules'][0]['state']);

        $data = $this->call('qbank_academictoolkit_get_pool_depth', ['contextid' => $this->bankcontext->id,
            'rules' => json_encode([['categoryid' => $this->category->id, 'count' => 0]])]);
        $this->assertNotEmpty($data['errors']);
    }

    /**
     * Load quiz helpers before tests that add slots.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
    }
}
