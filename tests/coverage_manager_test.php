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

use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\rollup_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\coverage_manager::class)]
/**
 * Tests of outcome mapping, tag mirroring and the coverage matrix.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\coverage_manager
 */
final class coverage_manager_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_assign_mirrors_tags_and_matrix(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::save_bank_settings(
            $this->bankcontext,
            'outcome_accreditation',
            ['lo_target' => 2],
            ['LO-1' => 'Describe', 'LO-2' => 'Apply']
        );
        $q1 = $this->create_mc();
        $q2 = $this->create_mc();
        $q3 = $this->create_mc();

        $sink = $this->redirectEvents();
        $count = coverage_manager::assign($this->bankcontext, [$this->entry_of($q1->id), $this->entry_of($q2->id)], 'lo-1', 3);
        $this->assertSame(2, $count);
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\outcomes_assigned));

        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $q1->id);
        $this->assertContains('LO-1', $tags);
        $this->assertContains('bloom-apply', $tags);

        // Change only the Bloom level: the old level tag goes, the outcome tag stays.
        coverage_manager::assign($this->bankcontext, [$this->entry_of($q1->id)], null, 4);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $q1->id);
        $this->assertContains('LO-1', $tags);
        $this->assertContains('bloom-analyze', $tags);
        $this->assertNotContains('bloom-apply', $tags);
        $this->assertSame(4, entry_meta::get($this->entry_of($q1->id))->bloomlevel);

        $matrix = coverage_manager::matrix($this->bankcontext);
        $this->assertSame(1, $matrix['untagged']);
        $this->assertSame(3, $matrix['total']);
        $lo1 = $matrix['rows'][0];
        $this->assertSame('LO-1', $lo1['code']);
        $this->assertSame(1, $lo1['cells'][2]['count']);
        $this->assertSame('low', $lo1['cells'][2]['state']);
        $this->assertSame('empty', $matrix['rows'][1]['cells'][0]['state']);

        // Entries of another bank are ignored.
        $other = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $this->assertSame(0, coverage_manager::assign(
            \context_module::instance($other->cmid),
            [$this->entry_of($q3->id)],
            'LO-9',
            null
        ));
    }

    public function test_gaps_of_a_cloze_question_are_not_counted(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::save_bank_settings($this->bankcontext, 'outcome_accreditation', [], ['LO-1' => 'Describe']);
        // The teacher starts a question from a cell of the matrix. The gaps are saved before the question itself.
        $SESSION->qbank_academictoolkit_pretag = (object)[
            'contextid' => (int)$this->bankcontext->id, 'code' => 'LO-1', 'bloom' => 2, 'expires' => time() + HOURSECS,
        ];
        $question = $this->question_generator()->create_question('multianswer', 'twosubq', ['category' => $this->category->id]);

        $meta = entry_meta::get($this->entry_of((int)$question->id));
        $this->assertSame('LO-1', $meta->outcomecode);
        $matrix = coverage_manager::matrix($this->bankcontext);
        $this->assertSame(1, $matrix['total']);
        $this->assertSame(0, $matrix['untagged']);
        $this->assertSame(1, rollup_manager::bank_summary($this->bankcontext)['total']);
        $courses = rollup_manager::courses(\context_coursecat::instance($this->course->category))['courses'];
        $this->assertSame([1], array_column($courses, 'total'));
    }

    /**
     * The list of questions in the export follows the rights of the question bank. Assistants see the matrix only.
     */
    public function test_audit_list_follows_question_rights(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        foreach (['Of the assistant' => $assistant, 'Of the teacher' => $teacher] as $name => $author) {
            $q = $this->create_mc(['name' => $name]);
            $DB->set_field('question', 'createdby', $author->id, ['id' => $q->id]);
            $this->toolkit_generator()->set_entry_meta((int)$q->id, ['outcomecode' => 'LO-1']);
        }
        $names = function (\stdClass $user): ?array {
            $this->setUser($user);
            $rs = coverage_manager::audit_recordset($this->bankcontext);
            return $rs ? array_column(iterator_to_array($rs), 'name') : null;
        };
        $this->assertSame(['Of the assistant', 'Of the teacher'], $names($teacher));
        $this->assertNull($names($assistant));
        $this->assertSame(2, coverage_manager::matrix($this->bankcontext)['total']);

        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/question:viewmine', CAP_ALLOW, $role, $this->bankcontext, true);
        $this->assertSame(['Of the assistant'], $names($assistant));
    }

    public function test_bad_bloom_level(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $q = $this->create_mc();
        $this->expectException(\moodle_exception::class);
        coverage_manager::assign($this->bankcontext, [$this->entry_of($q->id)], null, 9);
    }
}
