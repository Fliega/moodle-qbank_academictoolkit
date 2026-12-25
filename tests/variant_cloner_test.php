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

use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\variant_cloner;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\variant_cloner::class)]
/**
 * Tests of the Variant Studio back end.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\variant_cloner
 */
final class variant_cloner_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_tokens_and_substitution(): void {
        $data = (object)['questiontext' => 'R = {{ r }} ohm, I = {{i}} A, {not} {{9bad}}',
            'options' => (object)['answers' => [(object)['answer' => '{{v}} V']]]];
        $this->assertSame(['r', 'i', 'v'], variant_cloner::find_tokens($data));
        $copy = variant_cloner::substitute($data, ['r' => '10', 'i' => '2', 'v' => '20']);
        $this->assertSame('R = 10 ohm, I = 2 A, {not} {{9bad}}', $copy->questiontext);
        $this->assertSame('20 V', $copy->options->answers[0]->answer);
        $this->assertSame('{{v}} V', $data->options->answers[0]->answer, 'The original must stay unchanged.');
    }

    public function test_values_are_plain_text(): void {
        $data = (object)['questiontext' => '<p title="{{r}}">{{r}}</p>', 'questiontextformat' => FORMAT_HTML,
            'options' => (object)['answers' => [
                (object)['answer' => '{{r}}', 'answerformat' => FORMAT_MOODLE],
                (object)['answer' => '{{r}}', 'answerformat' => FORMAT_HTML],
            ]]];
        $copy = variant_cloner::substitute($data, ['r' => 'n<b & "c"']);
        $escaped = 'n&lt;b &amp; &quot;c&quot;';
        $this->assertSame('<p title="' . $escaped . '">' . $escaped . '</p>', $copy->questiontext);
        $this->assertSame('n<b & "c"', $copy->options->answers[0]->answer);
        $this->assertSame($escaped, $copy->options->answers[1]->answer);
    }

    public function test_parse_table(): void {
        [$header, $rows] = variant_cloner::parse_table("{{r}}\ti\n10\t2\n\n12\t\"3,5\"\n");
        $this->assertSame(['r', 'i'], $header);
        $this->assertSame([['10', '2'], ['12', '3,5']], $rows);
        [$header, $rows] = variant_cloner::parse_table("r,i\n1,2");
        $this->assertSame([['1', '2']], $rows);
    }

    public function test_validate(): void {
        $this->resetAfterTest();
        $this->assertSame([], variant_cloner::validate(['r'], ['r'], [['1'], ['2']]));
        $errors = variant_cloner::validate(['r', 'i'], ['r', 'x'], [['1', '2'], ['1', '2'], ['', '3']]);
        $messages = implode(' | ', array_column($errors, 'message'));
        $this->assertStringContainsString('token i', $messages);
        $this->assertStringContainsString('column x', $messages);
        $this->assertStringContainsString('repeats row 1', $messages);
        $this->assertStringContainsString('Row 3 has no value', $messages);
        $this->assertNotEmpty(variant_cloner::validate([], [], []));
        $this->assertNotEmpty(variant_cloner::validate(['r'], ['r'], [['1'], ['2'], ['3']], 2));
    }

    public function test_mint_creates_native_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $base = $this->create_mc([
            'questiontext' => ['text' => '<p>A resistor of {{r}} ohm carries {{i}} A. Voltage?</p>', 'format' => FORMAT_HTML],
        ]);
        $this->toolkit_generator()->set_entry_meta((int)$base->id, ['outcomecode' => 'LO-2', 'bloomlevel' => 3]);

        $sink = $this->redirectEvents();
        $ids = variant_cloner::mint((int)$base->id, ['r', 'i'], [['10', '2'], ['12', '3']]);
        $this->assertCount(2, $ids);

        $first = \question_bank::load_question_data($ids[0]);
        $this->assertStringContainsString('10 ohm carries 2 A', $first->questiontext);
        $this->assertSame('multichoice', $first->qtype);
        $this->assertCount(4, $first->options->answers);
        $category = $DB->get_record('question_categories', ['id' => $first->category]);
        $this->assertSame('Variants - ' . $base->name, $category->name);
        $this->assertEquals($this->category->id, $category->parent);

        $meta = entry_meta::get((int)$first->questionbankentryid);
        $this->assertSame($this->entry_of((int)$base->id), $meta->variantparentid);
        $this->assertSame('LO-2', $meta->outcomecode);
        $this->assertSame(3, $meta->bloomlevel);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $ids[1]);
        $this->assertContains('variant-grp-' . $this->entry_of((int)$base->id), $tags);

        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\variants_created);
        $this->assertCount(1, $events);
        $this->assertSame(2, reset($events)->other['count']);
    }
}
