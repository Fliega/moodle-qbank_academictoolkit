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

namespace qbank_academictoolkit\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;
use qbank_academictoolkit\toolkit_test_helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\privacy\provider::class)]
/**
 * Privacy provider tests.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\privacy\provider
 */
final class provider_test extends provider_testcase {
    use toolkit_test_helper;

    /** @var \stdClass reviewer */
    private $reviewer;
    /** @var \stdClass other user */
    private $other;
    /** @var \stdClass question */
    private $question;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->create_bank();
        $this->reviewer = $this->getDataGenerator()->create_user(['firstname' => 'Lena', 'lastname' => 'Müller']);
        $this->other = $this->getDataGenerator()->create_user(['firstname' => 'James', 'lastname' => 'Carter']);
        $this->getDataGenerator()->enrol_user($this->reviewer->id, $this->course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($this->other->id, $this->course->id, 'editingteacher');

        $this->setUser($this->reviewer);
        $this->question = $this->create_mc(['status' => 'draft']);
        review_manager::approve((int)$this->question->id, 'Klar formuliert');
        profile_manager::set_purpose($this->bankcontext, 'highstakes_exam');

        $this->setUser($this->other);
        $q2 = $this->create_mc(['status' => 'draft']);
        review_manager::approve((int)$q2->id, 'Fine');
    }

    public function test_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('qbank_academictoolkit'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertContains('qbank_academictoolkit_review', $names);
        $this->assertContains('qbank_academictoolkit_entry_meta', $names);
        $this->assertContains('qbank_academictoolkit_expandall', $names);
    }

    public function test_contexts_and_users(): void {
        $contexts = provider::get_contexts_for_userid((int)$this->reviewer->id)->get_contextids();
        $this->assertContains((int)$this->bankcontext->id, array_map('intval', $contexts));

        $userlist = new userlist($this->bankcontext, 'qbank_academictoolkit');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(
            [(int)$this->reviewer->id, (int)$this->other->id],
            array_map('intval', $userlist->get_userids())
        );
    }

    public function test_export(): void {
        $this->export_context_data_for_user((int)$this->reviewer->id, $this->bankcontext, 'qbank_academictoolkit');
        $data = writer::with_context($this->bankcontext)->get_data([get_string('pluginname', 'qbank_academictoolkit')]);
        $this->assertCount(1, $data->reviews);
        $this->assertSame('Klar formuliert', $data->reviews[0]['comment']);
        $this->assertNotNull($data->bankprofilemodified);
    }

    public function test_export_preferences(): void {
        set_user_preference('qbank_academictoolkit_expandall', 1, $this->reviewer);
        provider::export_user_preferences((int)$this->reviewer->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('qbank_academictoolkit');
        $this->assertNotEmpty((array)$prefs);
    }

    public function test_delete_for_user(): void {
        global $DB;
        $list = new approved_contextlist($this->reviewer, 'qbank_academictoolkit', [$this->bankcontext->id]);
        provider::delete_data_for_user($list);
        $this->assertSame(0, $DB->count_records('qbank_academictoolkit_review', ['userid' => $this->reviewer->id]));
        $this->assertSame(1, $DB->count_records('qbank_academictoolkit_review', ['userid' => $this->other->id]));
        $this->assertSame(0, $DB->count_records('qbank_academictoolkit_bank_profile', ['usermodified' => $this->reviewer->id]));
    }

    public function test_delete_for_users_and_context(): void {
        global $DB;
        provider::delete_data_for_users(new approved_userlist(
            $this->bankcontext,
            'qbank_academictoolkit',
            [$this->other->id]
        ));
        $this->assertSame(1, $DB->count_records('qbank_academictoolkit_review'));
        provider::delete_data_for_all_users_in_context($this->bankcontext);
        $this->assertSame(0, $DB->count_records('qbank_academictoolkit_review'));
    }
}
