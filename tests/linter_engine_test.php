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
use qbank_academictoolkit\manager\linter_engine;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\linter_engine::class)]
/**
 * Tests of the pre-flight linter.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\linter_engine
 */
final class linter_engine_test extends \advanced_testcase {
    use toolkit_test_helper;

    /**
     * Build question data for the linter.
     *
     * @param string $text
     * @param array $answers list of [text, fraction, feedback]
     * @return \stdClass
     */
    protected function question(string $text, array $answers = []): \stdClass {
        $list = [];
        foreach ($answers as $i => [$answer, $fraction, $feedback]) {
            $list[$i + 1] = (object)['id' => $i + 1, 'answer' => $answer, 'fraction' => $fraction, 'feedback' => $feedback];
        }
        return (object)['qtype' => 'multichoice', 'questiontext' => $text, 'defaultmark' => 1,
            'options' => (object)['answers' => $list]];
    }

    /**
     * Codes of the findings.
     *
     * @param array $issues
     * @return string[]
     */
    protected function codes(array $issues): array {
        return array_column($issues, 'code');
    }

    public function test_clean_question_passes(): void {
        $this->resetAfterTest();
        [$status, $issues] = (new linter_engine())->lint($this->question('<p>Which unit measures resistance?</p>', [
            ['Ohm', 1, ''], ['Volt', 0, ''], ['Ampere', 0, ''], ['Watt', 0, ''],
        ]));
        $this->assertSame(toolkit::LINT_PASS, $status);
        $this->assertSame([], $issues);
    }

    public function test_image_without_alt_is_error_with_fix(): void {
        $this->resetAfterTest();
        [$status, $issues] = (new linter_engine())->lint($this->question(
            '<p>Look <img src="a.png"> and <img src="b.png" alt=""></p>',
            [['A', 1, ''], ['B', 0, '']]
        ));
        $this->assertSame(toolkit::LINT_ERROR, $status);
        $this->assertContains('imgalt', $this->codes($issues));
        $this->assertContains('imgaltempty', $this->codes($issues));
        $this->assertSame('alttext', $issues[0]['fix']);
        $this->assertSame(0, $issues[0]['index']);
    }

    public function test_set_image_alt_only_touches_the_tag(): void {
        $html = '<p>x <img src="a.png"> y <img alt="old" src="b.png"></p>';
        $fixed = linter_engine::set_image_alt($html, 1, 'Circuit "B"');
        $this->assertSame('<p>x <img src="a.png"> y <img alt="Circuit &quot;B&quot;" src="b.png"></p>', $fixed);
        $images = linter_engine::find_images($fixed);
        $this->assertNull($images[0]['alt']);
        $this->assertSame('Circuit "B"', $images[1]['alt']);
        // Dollar signs and backslashes are text, not references of a pattern.
        $fixed = linter_engine::set_image_alt($html, 0, 'Price $15 \\1');
        $this->assertSame('Price $15 \\1', linter_engine::find_images($fixed)[0]['alt']);
        $this->expectException(\moodle_exception::class);
        linter_engine::set_image_alt($html, 5, 'x');
    }

    public function test_item_writing_flaws(): void {
        $this->resetAfterTest();
        [$status, $issues] = (new linter_engine())->lint($this->question('<table><tr><td>1</td></tr></table>', [
            ['The resistance grows in proportion to the length of the conductor', 1, ''],
            ['Never', 0, 'Wrong, the resistance grows in proportion to the length of the conductor'],
            ['It falls', 0, ''],
        ]));
        $codes = $this->codes($issues);
        $this->assertSame(toolkit::LINT_WARNING, $status);
        $this->assertContains('tableheader', $codes);
        $this->assertContains('lengthcluing', $codes);
        $this->assertContains('qualifier', $codes);
        $this->assertContains('feedbackleak', $codes);
    }

    public function test_scoring_errors(): void {
        $this->resetAfterTest();
        $q = $this->question('Pick one', [['A', 0, ''], ['A', 0, '']]);
        $q->defaultmark = 0;
        [$status, $issues] = (new linter_engine())->lint($q);
        $this->assertSame(toolkit::LINT_ERROR, $status);
        $this->assertContains('defaultmark', $this->codes($issues));
        $this->assertContains('duplicateanswer', $this->codes($issues));
        $this->assertContains('nocorrect', $this->codes($issues));
    }

    public function test_lint_and_store_and_message(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $q = $this->create_mc(['questiontext' => ['text' => '<p>Read the circuit <img src="x.png"></p>',
            'format' => FORMAT_HTML]]);
        $meta = linter_engine::lint_and_store((int)$q->id);
        $this->assertSame(toolkit::LINT_ERROR, $meta->lintstatus);
        $this->assertSame((int)$q->id, $meta->lintversion);
        $this->assertNotEmpty($meta->texthash);
        $issues = json_decode($meta->lintissuesjson, true);
        $this->assertStringContainsString('alternative text', linter_engine::message($issues[0]));
    }
}
