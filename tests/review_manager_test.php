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

use core_question\local\bank\question_version_status;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\review_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\actions\bulk_review_action::class)]
/**
 * Tests of the review workflow and retirement.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\review_manager
 * @covers     \qbank_academictoolkit\actions\bulk_review_action
 */
final class review_manager_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_approve_and_return(): void {
        global $DB;
        $this->resetAfterTest();
        $this->create_bank();
        $author = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($author);
        $q = $this->create_mc(['status' => question_version_status::QUESTION_STATUS_DRAFT]);
        $this->setAdminUser();

        $messages = $this->redirectMessages();
        $sink = $this->redirectEvents();
        review_manager::approve((int)$q->id, 'Fine');
        $this->assertSame('ready', $DB->get_field('question_versions', 'status', ['questionid' => $q->id]));
        review_manager::return_to_author((int)$q->id, 'Fix the units');
        $this->assertSame('draft', $DB->get_field('question_versions', 'status', ['questionid' => $q->id]));

        $history = review_manager::history($this->entry_of($q->id));
        $this->assertCount(2, $history);
        $this->assertSame('returned', $history[0]->decision);
        $this->assertSame('Fix the units', $history[0]->reviewcomment);
        $this->assertCount(2, $messages->get_messages());
        $classes = array_map(fn($e) => get_class($e), $sink->get_events());
        $this->assertContains(event\question_approved::class, $classes);
        $this->assertContains(event\question_returned::class, $classes);
        foreach ($sink->get_events() as $e) {
            if ($e instanceof event\question_approved) {
                $this->assertEquals($author->id, $e->relateduserid);
            }
        }

        // Somebody who has left the course is not told any more.
        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual']);
        $enrol->update_user_enrol($instance, $author->id, ENROL_USER_SUSPENDED);
        review_manager::approve((int)$q->id, 'Fine');
        $enrol->unenrol_user($instance, $author->id);
        review_manager::return_to_author((int)$q->id, 'Fix the units');
        $this->assertCount(2, $messages->get_messages());

        $this->expectException(\moodle_exception::class);
        review_manager::return_to_author((int)$q->id, '  ');
    }

    public function test_strict_mode_blocks_errors(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::save_bank_settings($this->bankcontext, 'general', ['block_ready_on_lint_error' => 1], []);
        $q = $this->create_mc(['status' => 'draft', 'questiontext' => ['text' => '<img src="x.png">', 'format' => FORMAT_HTML]]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorblockedbylint', 'qbank_academictoolkit'));
        review_manager::approve((int)$q->id);
    }

    public function test_assign_reviewer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $q = $this->create_mc();
        $this->assertArrayHasKey($teacher->id, review_manager::reviewer_menu($this->bankcontext));
        $this->assertSame(1, review_manager::assign_reviewer([$this->entry_of($q->id)], (int)$teacher->id, $this->bankcontext));
        $this->assertSame((int)$teacher->id, entry_meta::get($this->entry_of($q->id))->revieweruserid);
        $this->expectException(\moodle_exception::class);
        review_manager::assign_reviewer([$this->entry_of($q->id)], (int)$student->id, $this->bankcontext);
    }

    public function test_retire(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $q1 = $this->create_mc();
        $q2 = $this->create_mc();
        $sink = $this->redirectEvents();
        $this->assertSame(2, review_manager::retire([$q1->id, $q2->id, 999999], $this->bankcontext));
        $pool = review_manager::revision_pool($this->bankcontext);
        $this->assertEquals($pool->id, $DB->get_field(
            'question_bank_entries',
            'questioncategoryid',
            ['id' => $this->entry_of($q1->id)]
        ));
        $this->assertSame('draft', $DB->get_field('question_versions', 'status', ['questionid' => $q2->id]));
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\questions_retired));
    }

    /**
     * The bulk action is offered to people who can edit questions, not to everybody who sees the toolkit.
     */
    public function test_bulk_review_needs_edit_rights(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $action = new actions\bulk_review_action($this->createStub(\core_question\local\bank\view::class));
        $capabilities = $action->get_bulk_action_capabilities();

        $this->assertTrue(has_capability('qbank/academictoolkit:view', $this->bankcontext, $assistant));
        $this->assertFalse(has_any_capability($capabilities, $this->bankcontext, $assistant));
        $this->assertTrue(has_any_capability($capabilities, $this->bankcontext, $teacher));
    }
}
