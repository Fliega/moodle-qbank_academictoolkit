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

use qbank_academictoolkit\manager\blueprint_assembler;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\blueprint_assembler::class)]
/**
 * Tests of blueprints, pool depth and assembly.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\blueprint_assembler
 */
final class blueprint_assembler_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_clean_rules_validation(): void {
        $this->resetAfterTest();
        $this->create_bank();
        [$clean, $errors] = blueprint_assembler::clean_rules([
            ['count' => 0, 'categoryid' => 999999, 'bloomlevels' => [3, 9], 'outcomecode' => 'lo 1'],
        ], $this->bankcontext);
        $this->assertSame(['categoryid', 'count'], array_column($errors, 'field'));
        $this->assertSame([3], $clean[0]['bloomlevels']);
        $this->assertSame('LO1', $clean[0]['outcomecode']);
        $this->assertSame(180, $clean[0]['cooldown_days']);
        [, $errors] = blueprint_assembler::clean_rules([], $this->bankcontext);
        $this->assertNotEmpty($errors);
    }

    public function test_pool_depth_and_cooldown_relax(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $questions = [];
        for ($i = 0; $i < 4; $i++) {
            $questions[] = $this->create_mc();
        }
        // Two questions were used 100 days ago.
        foreach (array_slice($questions, 0, 2) as $q) {
            $this->toolkit_generator()->set_entry_meta((int)$q->id, ['lastexposedtime' => time() - 100 * DAYSECS,
                'exposurecount' => 1]);
        }
        [$rules] = blueprint_assembler::clean_rules([['count' => 3, 'cooldown_days' => 180]], $this->bankcontext);
        $depth = blueprint_assembler::pool_depth($rules, $this->bankcontext);
        $this->assertSame(2, $depth[0]['eligible']);
        $this->assertSame('short', $depth[0]['state']);
        $this->assertSame(90, $depth[0]['relaxdays']);
        $this->assertSame(4, $depth[0]['relaxeligible']);

        [$rules] = blueprint_assembler::clean_rules([['count' => 2, 'cooldown_days' => 0]], $this->bankcontext);
        $this->assertSame('healthy', blueprint_assembler::pool_depth($rules, $this->bankcontext)[0]['state']);
    }

    public function test_assemble_into_quiz(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $q1 = $this->create_mc();
        $q2 = $this->create_mc();
        $q3 = $this->create_mc();
        $this->toolkit_generator()->set_entry_meta((int)$q1->id, ['outcomecode' => 'LO-1', 'exposurecount' => 3]);
        $this->toolkit_generator()->set_entry_meta((int)$q2->id, ['outcomecode' => 'LO-1']);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);

        [$rules] = blueprint_assembler::clean_rules([
            ['count' => 1, 'outcomecode' => 'LO-1', 'mark' => 2, 'cooldown_days' => 0],
            ['count' => 2, 'cooldown_days' => 0],
        ], $this->bankcontext);
        $sink = $this->redirectEvents();
        $this->assertSame(3, blueprint_assembler::assemble($rules, $this->bankcontext, (int)$quiz->cmid));

        $slots = $DB->get_records('quiz_slots', ['quizid' => $quiz->id], 'slot');
        $this->assertCount(3, $slots);
        // The least exposed LO-1 question goes first, with the rule mark.
        $first = reset($slots);
        $this->assertEquals(2, $first->maxmark);
        $entry = $DB->get_field(
            'question_references',
            'questionbankentryid',
            ['component' => 'mod_quiz', 'questionarea' => 'slot', 'itemid' => $first->id]
        );
        $this->assertEquals($this->entry_of($q2->id), $entry);
        $this->assertEquals(4, $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->id]));
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\exam_assembled));

        // Nothing left: a second run must fail and add nothing.
        try {
            blueprint_assembler::assemble($rules, $this->bankcontext, (int)$quiz->cmid);
            $this->fail('Short pool accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorpoolshort', $e->errorcode);
        }
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));
    }

    public function test_blueprint_crud(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $id = $this->toolkit_generator()->create_blueprint(['contextid' => $this->bankcontext->id, 'name' => 'Final',
            'rules' => [['count' => 5]]]);
        $list = blueprint_assembler::get_blueprints($this->bankcontext);
        $this->assertSame('Final', $list[$id]->name);
        $this->assertSame(5, $list[$id]->rules[0]['count']);
        blueprint_assembler::delete($this->bankcontext, $id);
        $this->assertSame([], blueprint_assembler::get_blueprints($this->bankcontext));
    }
}
