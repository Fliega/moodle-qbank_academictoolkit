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

namespace qbank_academictoolkit\event;

use qbank_academictoolkit\toolkit_test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\event\toolkit_event_base::class)]
/**
 * Every event can be fired, validates its data and describes itself.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\event\toolkit_event_base
 */
final class events_test extends \advanced_testcase {
    use toolkit_test_helper;

    /**
     * Event classes with the context kind and the other data they need.
     *
     * @return array
     */
    public static function event_provider(): array {
        return [
            ['bank_purpose_updated', 'bank', 'profile', ['purpose' => 'general']],
            ['bank_settings_updated', 'bank', 'profile', []],
            ['lint_quickfix_applied', 'bank', 'question', ['fix' => 'alttext']],
            ['question_approved', 'bank', 'question', []],
            ['question_returned', 'bank', 'question', []],
            ['outcomes_assigned', 'bank', null, ['count' => 3]],
            ['questions_retired', 'bank', null, ['count' => 2]],
            ['variants_created', 'bank', 'question', ['count' => 5]],
            ['blueprint_created', 'bank', 'blueprint', []],
            ['blueprint_updated', 'bank', 'blueprint', []],
            ['blueprint_deleted', 'bank', 'blueprint', []],
            ['exam_assembled', 'bank', null, ['quizid' => 7, 'count' => 20]],
            ['coverage_exported', 'bank', null, ['format' => 'csv']],
            ['toolkit_viewed', 'bank', null, ['view' => 'overview']],
            ['import_completed', 'bank', null, ['count' => 4]],
            ['rollup_viewed', 'category', null, []],
            ['readiness_reminder_sent', 'category', null, ['count' => 2]],
            ['psychometrics_synced', 'system', null, ['updated' => 9, 'automatic' => true]],
            ['hygiene_completed', 'system', null, ['exposed' => 4, 'flagged' => 1, 'automatic' => true]],
            ['policy_created', 'system', 'policy', []],
            ['policy_updated', 'system', 'policy', []],
            ['policy_deleted', 'system', 'policy', []],
            ['policy_assigned', 'category', null, ['policyid' => 3, 'locked' => 1]],
        ];
    }

    /**
     * Fire one event and check what ends up in the sink.
     *
     * @param string $name
     * @param string $contextkind
     * @param string|null $objectkind
     * @param array $other
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('event_provider')]
    public function test_event(string $name, string $contextkind, ?string $objectkind, array $other): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $context = match ($contextkind) {
            'bank' => $this->bankcontext,
            'category' => \context_coursecat::instance((int)$this->course->category),
            default => \context_system::instance(),
        };
        $data = ['context' => $context, 'other' => $other];
        if ($objectkind !== null) {
            $data['objectid'] = $objectkind === 'question' ? (int)$this->create_mc()->id : 42;
        }
        if (!empty($other['automatic'])) {
            $data['userid'] = 0;
        }
        $class = '\\qbank_academictoolkit\\event\\' . $name;
        $sink = $this->redirectEvents();
        $class::fire($data);
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf($class, $event);
        $this->assertEquals($context, $event->get_context());
        $this->assertNotEmpty($event->get_name());
        $this->assertNotEmpty($event->get_description());
        if (!empty($other['automatic'])) {
            $this->assertStringContainsString('automatic', $event->get_description());
            $this->assertSame(0, (int)$event->userid);
        }
        $url = $event->get_url();
        $this->assertTrue($url === null || $url instanceof \moodle_url);
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Missing required data is rejected.
     */
    public function test_validation(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $this->expectException(\coding_exception::class);
        exam_assembled::create(['context' => $this->bankcontext, 'other' => ['count' => 1]]);
    }
}
