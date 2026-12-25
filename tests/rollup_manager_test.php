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

use qbank_academictoolkit\manager\rollup_manager;

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\rollup_manager::class)]
/**
 * Tests of the department readiness page.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\rollup_manager
 */
final class rollup_manager_test extends \advanced_testcase {
    public function test_reminder_keeps_the_text_of_the_note(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id, 'fullname' => 'Research & design']);
        $other = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_and_enrol($other, 'editingteacher');

        $sink = $this->redirectMessages();
        $context = \context_coursecat::instance($category->id);
        $sent = rollup_manager::send_reminders($context, [$course->id, $other->id], 'Readiness <80 % & falling');
        $messages = $sink->get_messages_by_component('qbank_academictoolkit');

        $this->assertSame(1, $sent);
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertEquals($teacher->id, $message->useridto);
        $this->assertStringContainsString('Readiness <80 % & falling', $message->fullmessage);
        $this->assertStringContainsString('Research & design', $message->subject . $message->fullmessage);
    }
}
