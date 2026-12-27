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

use qbank_academictoolkit\manager\policy_manager;
use qbank_academictoolkit\manager\profile_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\profile_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\policy_manager::class)]
/**
 * Tests of profile resolution and policy precedence.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\profile_manager
 * @covers     \qbank_academictoolkit\manager\policy_manager
 */
final class profile_manager_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_defaults_and_purpose_change(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $profile = profile_manager::get_profile($this->bankcontext);
        $this->assertSame('general', $profile->purpose);
        $this->assertNotContains('psychometrics', $profile->features);
        $this->assertSame(180, $profile->thresholds['cooldown_days']);

        $sink = $this->redirectEvents();
        $profile = profile_manager::set_purpose($this->bankcontext, 'highstakes_exam');
        $this->assertContains('psychometrics', $profile->features);
        $this->assertContains('blueprint', $profile->features);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\bank_purpose_updated);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame('highstakes_exam', $event->other['purpose']);
        $this->assertEquals($this->bankcontext, $event->get_context());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());
        $this->assertNotEmpty($event->get_description());
    }

    public function test_unknown_purpose_rejected(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $this->expectException(\moodle_exception::class);
        profile_manager::set_purpose($this->bankcontext, 'nonsense');
    }

    public function test_bank_settings_override_site_defaults(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::save_bank_settings(
            $this->bankcontext,
            'outcome_accreditation',
            ['cooldown_days' => 30, 'min_discrimination' => '0.25', 'unknown' => 5],
            ['lo-1 ' => 'Describe', '' => 'x']
        );
        $profile = profile_manager::get_profile($this->bankcontext);
        $this->assertSame('outcome_accreditation', $profile->purpose);
        $this->assertSame(30, $profile->thresholds['cooldown_days']);
        $this->assertSame(0.25, $profile->thresholds['min_discrimination']);
        $this->assertSame(['LO-1' => 'Describe'], $profile->outcomes);
        $this->assertArrayNotHasKey('unknown', $profile->thresholds);
    }

    public function test_less_than_sign_in_outcomes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $text = "LO-1 | Explain p<0.05 & more\nLO-2 | Compare x<y\nLO-3 | <b>Describe</b>\nLO-4 | A <<b>img src=x>";
        $page = new \moodle_page();
        $page->set_context($this->bankcontext);
        $page->set_url('/question/bank/academictoolkit/toolkit.php');
        $GLOBALS['PAGE'] = $page;
        form\bank_settings_form::mock_submit(['outcomes' => $text, 'purpose' => 'general', 'cmid' => $this->qbank->cmid]);
        $form = new form\bank_settings_form(null, ['cmid' => $this->qbank->cmid]);
        [$outcomes] = form\bank_settings_form::parse_outcomes($form->get_data()->outcomes);
        profile_manager::save_bank_settings($this->bankcontext, 'general', [], $outcomes);
        $expected = ['LO-1' => 'Explain p<0.05 & more', 'LO-2' => 'Compare x<y', 'LO-3' => 'Describe', 'LO-4' => 'A '];
        $this->assertSame($expected, profile_manager::get_profile($this->bankcontext)->outcomes);

        $question = $this->create_mc();
        $report = \core_external\external_api::clean_returnvalue(
            external\get_lint_report::execute_returns(),
            external\get_lint_report::execute((int)$question->id)
        );
        $this->assertSame(array_values($expected), array_column($report['outcomes'], 'description'));
    }

    public function test_locked_policy_wins(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::save_bank_settings($this->bankcontext, 'general', ['cooldown_days' => 10], []);

        // Unlocked policy: the bank's own values still win.
        $policyid = $this->toolkit_generator()->create_policy(['name' => 'Medicine', 'purpose' => 'highstakes_exam',
            'cooldown_days' => 365, 'min_discrimination' => 0.2, 'categoryid' => $this->course->category, 'locked' => 0]);
        $profile = profile_manager::get_profile($this->bankcontext);
        $this->assertSame(10, $profile->thresholds['cooldown_days']);
        $this->assertSame(0.2, $profile->thresholds['min_discrimination']);
        $this->assertSame('general', $profile->purpose);
        $this->assertFalse($profile->locked);

        // Locked: policy values and purpose are forced.
        policy_manager::assign((int)$this->course->category, $policyid, true);
        $profile = profile_manager::get_profile($this->bankcontext);
        $this->assertTrue($profile->locked);
        $this->assertSame(365, $profile->thresholds['cooldown_days']);
        $this->assertSame('highstakes_exam', $profile->purpose);
        $this->assertSame('Medicine', $profile->policyname);

        $this->expectException(\moodle_exception::class);
        profile_manager::set_purpose($this->bankcontext, 'general');
    }

    public function test_nearest_category_policy(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $parent = $this->getDataGenerator()->create_category();
        $child = $this->getDataGenerator()->create_category(['parent' => $parent->id]);
        $this->course = $this->getDataGenerator()->create_course(['category' => $child->id]);
        $this->qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $context = \context_module::instance($this->qbank->cmid);
        $this->toolkit_generator()->create_policy(['name' => 'Faculty', 'cooldown_days' => 100, 'categoryid' => $parent->id]);
        $this->toolkit_generator()->create_policy(['name' => 'Department', 'cooldown_days' => 50, 'categoryid' => $child->id]);
        $this->assertSame('Department', policy_manager::policy_for_context($context)->name);
        $this->assertSame(50, profile_manager::get_profile($context)->thresholds['cooldown_days']);
    }

    /**
     * A bank follows the policy of its category as soon as its course or the category is moved.
     */
    public function test_policy_after_a_move(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $faculty = $this->getDataGenerator()->create_category();
        $department = $this->getDataGenerator()->create_category();
        $this->toolkit_generator()->create_policy(['name' => 'Faculty', 'cooldown_days' => 100, 'categoryid' => $faculty->id]);
        $name = fn() => profile_manager::get_profile(\context_module::instance($this->qbank->cmid))->policyname;
        $this->assertNull($name());

        move_courses([$this->course->id], $faculty->id);
        $this->assertSame('Faculty', $name());
        update_course((object)['id' => $this->course->id, 'category' => $department->id]);
        $this->assertNull($name());
        $department->change_parent($faculty->id);
        $this->assertSame('Faculty', $name());

        // Other changes of a course do not cost the cache.
        $cache = \cache::make('qbank_academictoolkit', 'profiles');
        update_course((object)['id' => $this->course->id, 'fullname' => 'New name']);
        $this->assertNotFalse($cache->get($this->bankcontext->id));
    }

    public function test_policy_crud(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        $id = policy_manager::save_policy((object)['name' => 'A', 'purpose' => '', 'cooldown_days' => 20]);
        policy_manager::save_policy((object)['id' => $id, 'name' => 'B', 'purpose' => 'full_suite']);
        $this->assertSame('B', policy_manager::get_policies()[$id]->name);
        try {
            policy_manager::save_policy((object)['name' => 'b']);
            $this->fail('Duplicate name accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorpolicyduplicate', $e->errorcode);
        }
        policy_manager::delete_policy($id);
        $this->assertSame([], policy_manager::get_policies());
        $classes = array_map(fn($e) => get_class($e), $sink->get_events());
        $this->assertContains(event\policy_created::class, $classes);
        $this->assertContains(event\policy_updated::class, $classes);
        $this->assertContains(event\policy_deleted::class, $classes);
    }
}
