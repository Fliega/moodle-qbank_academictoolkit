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
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/question/bank/academictoolkit/tests/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_qbank_academictoolkit_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_qbank_academictoolkit_plugin::class)]
/**
 * Toolkit data survives a course backup and restore.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qbank_academictoolkit_plugin
 * @covers     \restore_qbank_academictoolkit_plugin
 */
final class backup_restore_test extends \advanced_testcase {
    use toolkit_test_helper;

    /**
     * Back up the course and restore it into a new one.
     *
     * @param bool $userdata
     * @return int new course id
     */
    private function backup_and_restore(bool $userdata): int {
        global $USER, $CFG;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($userdata);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($backupid)
        );
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course(
            'Grundlagen der Statistik (Kopie)',
            'GDS2',
            $this->course->category
        );
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($userdata);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int)$newcourseid;
    }

    /**
     * New bank context in the restored course.
     *
     * @param int $courseid
     * @return \context_module
     */
    private function restored_bank(int $courseid): \context_module {
        $modinfo = get_fast_modinfo($courseid);
        $cms = $modinfo->get_instances_of('qbank');
        $this->assertCount(1, $cms);
        return \context_module::instance(reset($cms)->id);
    }

    public function test_backup_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        profile_manager::set_purpose($this->bankcontext, 'outcome_accreditation');
        $q = $this->create_mc(['name' => 'Standardabweichung', 'status' => 'draft']);
        $variant = $this->create_mc(['name' => 'Standardabweichung (Variante 1)']);
        $this->toolkit_generator()->set_entry_meta((int)$q->id, ['outcomecode' => 'LO-2', 'bloomlevel' => 3]);
        $this->toolkit_generator()->set_entry_meta((int)$variant->id, ['variantparentid' => $this->entry_of((int)$q->id)]);
        $this->toolkit_generator()->set_psychometrics((int)$q->id, ['facilityindex' => 64]);
        // Reviewers are enrolled teachers, so they are part of the backup.
        $teacher = $this->getDataGenerator()->create_and_enrol(
            $this->course,
            'editingteacher',
            ['firstname' => 'Lena', 'lastname' => 'Müller']
        );
        $this->setUser($teacher);
        review_manager::approve((int)$q->id, 'Passt');
        $this->setAdminUser();
        $this->toolkit_generator()->create_blueprint(['contextid' => $this->bankcontext->id, 'name' => 'Midterm',
            'rules' => [['categoryid' => $this->category->id, 'count' => 1]]]);

        $newcourseid = $this->backup_and_restore(true);
        $newbank = $this->restored_bank($newcourseid);

        $this->assertSame('outcome_accreditation', profile_manager::get_profile($newbank)->purpose);
        $newq = $DB->get_record_sql(
            "SELECT q.id, qv.questionbankentryid
                                       FROM {question} q
                                       JOIN {question_versions} qv ON qv.questionid = q.id
                                       JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                       JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                      WHERE qc.contextid = ? AND q.name = ?",
            [$newbank->id, 'Standardabweichung'],
            MUST_EXIST
        );
        $meta = entry_meta::get((int)$newq->questionbankentryid);
        $this->assertSame('LO-2', $meta->outcomecode);
        $this->assertSame(3, (int)$meta->bloomlevel);
        $newentry = ['questionbankentryid' => $newq->questionbankentryid];
        $this->assertTrue($DB->record_exists('qbank_academictoolkit_psychometrics', $newentry));
        $this->assertSame(1, $DB->count_records('qbank_academictoolkit_review', $newentry));

        $newvariant = $DB->get_field_sql(
            "SELECT qv.questionbankentryid
                                            FROM {question} q
                                            JOIN {question_versions} qv ON qv.questionid = q.id
                                            JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                            JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                           WHERE qc.contextid = ? AND q.name = ?",
            [$newbank->id, 'Standardabweichung (Variante 1)']
        );
        $this->assertSame((int)$newq->questionbankentryid, (int)entry_meta::get((int)$newvariant)->variantparentid);

        $blueprint = $DB->get_record('qbank_academictoolkit_blueprints', ['contextid' => $newbank->id], '*', MUST_EXIST);
        $this->assertSame('Midterm', $blueprint->name);
        $rules = json_decode($blueprint->rulesjson, true);
        $newcategory = $DB->get_field('question_categories', 'id', ['contextid' => $newbank->id, 'name' => $this->category->name]);
        $this->assertSame((int)$newcategory, (int)$rules[0]['categoryid']);
    }

    public function test_backup_restore_without_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $q = $this->create_mc(['status' => 'draft']);
        review_manager::approve((int)$q->id, 'Passt');
        $before = $DB->count_records('qbank_academictoolkit_review');
        // Figures as earlier versions stored them. "Uno" is an answer of the second version only.
        $answers = array_map(fn($text) => ['text' => $text, 'format' => FORMAT_HTML], ['Uno', 'Two', 'Three', 'Four']);
        $this->question_generator()->update_question($q, null, ['answer' => $answers]);
        $entry = fn(string $label, int $count): array => ['label' => $label, 'count' => $count, 'pct' => $count];
        $this->toolkit_generator()->set_psychometrics((int)$q->id, ['distractorjson' => json_encode([
            'one' => $entry('One', 30), 'uno' => $entry('Uno', 20), 'ann tag' => $entry('Ann Tag', 50)])]);

        $newbank = $this->restored_bank($this->backup_and_restore(false));
        $this->assertSame($before, $DB->count_records('qbank_academictoolkit_review'));
        $this->assertTrue($DB->record_exists_sql("SELECT 1 FROM {qbank_academictoolkit_entry_meta} m
                                                     JOIN {question_bank_entries} qbe ON qbe.id = m.questionbankentryid
                                                     JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                                    WHERE qc.contextid = ?", [$newbank->id]));
        $json = $DB->get_field_sql("SELECT p.distractorjson FROM {qbank_academictoolkit_psychometrics} p
                                      JOIN {question_bank_entries} qbe ON qbe.id = p.questionbankentryid
                                      JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                     WHERE qc.contextid = ?", [$newbank->id]);
        $this->assertEquals(['one' => ['count' => 30, 'pct' => 30], 'uno' => ['count' => 20, 'pct' => 20],
            manager\psychometric_sync::OTHER => ['count' => 50, 'pct' => 50]], json_decode($json, true));
    }

    /**
     * A backup file that was changed by hand brings no rules that the form would refuse, and no purpose that does not exist.
     */
    public function test_restore_checks_rules_and_purpose(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        $this->create_mc();
        $id = $this->toolkit_generator()->create_blueprint(['contextid' => $this->bankcontext->id, 'name' => 'p<0.05 & more']);
        $DB->set_field('qbank_academictoolkit_blueprints', 'rulesjson', json_encode(['text', ['count' => 999999, 'mark' => -5,
            'label' => '<img src=x onerror=alert(1)>Part A', 'bloomlevels' => 'all',
            'categoryid' => 'x', 'extra' => 1]]), ['id' => $id]);
        \qbank_academictoolkit\manager\profile_manager::set_purpose($this->bankcontext, 'highstakes_exam');
        $DB->set_field('qbank_academictoolkit_bank_profile', 'purpose', 'unheard_of', ['contextid' => $this->bankcontext->id]);

        $context = $this->restored_bank($this->backup_and_restore(false));
        $blueprints = array_values(\qbank_academictoolkit\manager\blueprint_assembler::get_blueprints($context));
        $this->assertSame('p<0.05 & more', $blueprints[0]->name);
        $this->assertSame(['', 'Part A'], array_column($blueprints[0]->rules, 'label'));
        $this->assertSame([0, 200], array_column($blueprints[0]->rules, 'count'));
        $this->assertArrayNotHasKey('extra', $blueprints[0]->rules[1]);
        $this->assertSame('general', \qbank_academictoolkit\manager\profile_manager::get_profile($context)->purpose);
    }
}
