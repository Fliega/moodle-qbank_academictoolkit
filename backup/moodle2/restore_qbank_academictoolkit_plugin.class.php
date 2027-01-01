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

/**
 * Restore of Academic Toolkit data attached to questions.
 *
 * Data is only restored for questions the restore created; when a question already
 * exists on the site, its entry keeps the data it has. Ids that point at other entries,
 * users or categories are mapped after all questions exist.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qbank_academictoolkit_plugin extends restore_qbank_plugin {
    /**
     * Paths handled under each question.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('qbat_entrymeta', $this->get_pathfor('/entrymeta')),
            new restore_path_element('qbat_psychometrics', $this->get_pathfor('/psychometrics')),
            new restore_path_element('qbat_review', $this->get_pathfor('/reviews/review')),
            new restore_path_element('qbat_bankprofile', $this->get_pathfor('/bankprofile')),
            new restore_path_element('qbat_blueprint', $this->get_pathfor('/blueprints/blueprint')),
        ];
    }

    /**
     * New entry and context of the question being restored, or null when it was not created.
     *
     * @return array|null [entryid, contextid, questionid]
     */
    protected function new_entry(): ?array {
        global $DB;
        $oldquestionid = $this->get_old_parentid('question');
        if (!$this->get_mappingid('question_created', $oldquestionid)) {
            return null;
        }
        $newquestionid = (int)$this->get_new_parentid('question');
        $row = $DB->get_record_sql("SELECT qv.questionbankentryid, qc.contextid
                                      FROM {question_versions} qv
                                      JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                      JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                     WHERE qv.questionid = ?", [$newquestionid]);
        return $row ? [(int)$row->questionbankentryid, (int)$row->contextid, $newquestionid] : null;
    }

    /**
     * Entry metadata.
     *
     * @param array $data
     */
    public function process_qbat_entrymeta($data) {
        global $DB;
        $data = (object)$data;
        if (!$target = $this->new_entry()) {
            return;
        }
        [$entryid] = $target;
        $oldparent = $data->variantparentid ? (int)$data->variantparentid : 0;
        unset($data->id);
        $data->questionbankentryid = $entryid;
        $data->variantparentid = null;
        $data->revieweruserid = $data->revieweruserid ? ($this->get_mappingid('user', $data->revieweruserid) ?: null) : null;
        $data->lintversion = 0;
        // A row may exist already when the question was checked while it was being restored.
        if ($existing = $DB->get_field('qbank_academictoolkit_entry_meta', 'id', ['questionbankentryid' => $entryid])) {
            $data->id = $existing;
            $DB->update_record('qbank_academictoolkit_entry_meta', $data);
            $newid = (int)$existing;
        } else {
            $newid = $DB->insert_record('qbank_academictoolkit_entry_meta', $data);
        }
        if ($oldparent) {
            // Parked in the id table: the plugin object does not live until after_restore.
            $this->set_mapping('qbat_variantparent', $newid, $oldparent);
        }
    }

    /**
     * Item statistics.
     *
     * @param array $data
     */
    public function process_qbat_psychometrics($data) {
        global $DB;
        $data = (object)$data;
        if (!$target = $this->new_entry()) {
            return;
        }
        [$entryid, , $questionid] = $target;
        if ($DB->record_exists('qbank_academictoolkit_psychometrics', ['questionbankentryid' => $entryid])) {
            return;
        }
        unset($data->id);
        $data->questionbankentryid = $entryid;
        $newid = $DB->insert_record('qbank_academictoolkit_psychometrics', $data);
        $this->set_mapping('qbat_psychometrics', $newid, $questionid);
    }

    /**
     * Review decision (only with user data).
     *
     * @param array $data
     */
    public function process_qbat_review($data) {
        global $DB;
        $data = (object)$data;
        if (!$target = $this->new_entry()) {
            return;
        }
        [$entryid, , $questionid] = $target;
        $userid = $this->get_mappingid('user', $data->userid);
        if ($data->userid && !$userid) {
            // The reviewer is not part of this restore; leave the decision out rather than attach it to someone else.
            return;
        }
        unset($data->id);
        $data->questionbankentryid = $entryid;
        $data->questionid = $questionid;
        $data->userid = (int)$userid;
        $DB->insert_record('qbank_academictoolkit_review', $data);
    }

    /**
     * Bank profile of the target bank.
     *
     * Module level question categories sit in the course context until their bank module is
     * restored, so the row is parked and moved to the bank in after_restore_question().
     *
     * @param array $data
     */
    public function process_qbat_bankprofile($data) {
        global $DB;
        $data = (object)$data;
        if (!$target = $this->new_entry()) {
            return;
        }
        [, $contextid, $questionid] = $target;
        unset($data->id);
        $data->contextid = $contextid;
        $data->usermodified = 0;
        if ($DB->record_exists('qbank_academictoolkit_bank_profile', ['contextid' => $contextid])) {
            // Never overwrite the profile of an existing bank (restore into an existing course).
            return;
        }
        $newid = $DB->insert_record('qbank_academictoolkit_bank_profile', $data);
        $this->set_mapping('qbat_bankprofile', $newid, $questionid);
    }

    /**
     * Blueprint of the target bank, parked like the profile.
     *
     * @param array $data
     */
    public function process_qbat_blueprint($data) {
        global $DB;
        $data = (object)$data;
        if (!$target = $this->new_entry()) {
            return;
        }
        [, $contextid, $questionid] = $target;
        unset($data->id);
        $data->contextid = $contextid;
        $data->usermodified = 0;
        $newid = $DB->insert_record('qbank_academictoolkit_blueprints', $data);
        $this->set_mapping('qbat_blueprint', $newid, $questionid);
    }

    /**
     * Current context of a restored question.
     *
     * @param int $questionid
     * @return int|null
     */
    protected function context_of_question(int $questionid): ?int {
        global $DB;
        $contextid = $DB->get_field_sql("SELECT qc.contextid
                                           FROM {question_versions} qv
                                           JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                           JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                          WHERE qv.questionid = ?", [$questionid]);
        return $contextid ? (int)$contextid : null;
    }

    /**
     * Parked rows of this restore that were not handled yet; marks them handled.
     *
     * @param string $itemname
     * @return array itemid => newitemid
     */
    protected function take_parked(string $itemname): array {
        global $DB;
        $params = ['backupid' => $this->get_restoreid(), 'itemname' => $itemname];
        $rows = $DB->get_records_select_menu(
            'backup_ids_temp',
            'backupid = :backupid AND itemname = :itemname AND newitemid <> 0',
            $params,
            '',
            'itemid, newitemid'
        );
        // This method can run once per question connection point; handle every row only once.
        $DB->set_field('backup_ids_temp', 'newitemid', 0, $params);
        return $rows;
    }

    /**
     * Map entry, category and context ids once every question and bank of the restore exists.
     */
    public function after_restore_question() {
        global $DB;
        foreach ($this->take_parked('qbat_variantparent') as $metaid => $oldparent) {
            $newparent = $this->get_mappingid('question_bank_entry', $oldparent);
            if ($newparent) {
                $DB->set_field('qbank_academictoolkit_entry_meta', 'variantparentid', $newparent, ['id' => $metaid]);
            }
        }

        // Backups of earlier versions hold what learners typed. The answers of all versions are known only now.
        \qbank_academictoolkit\manager\psychometric_sync::forget_typed_responses(
            array_keys($this->take_parked('qbat_psychometrics'))
        );

        $contexts = [];
        foreach ($this->take_parked('qbat_bankprofile') as $id => $questionid) {
            $contextid = $this->context_of_question((int)$questionid);
            if (
                !$contextid || $DB->record_exists_select(
                    'qbank_academictoolkit_bank_profile',
                    'contextid = ? AND id <> ?',
                    [$contextid, $id]
                )
            ) {
                $DB->delete_records('qbank_academictoolkit_bank_profile', ['id' => $id]);
                continue;
            }
            $DB->set_field('qbank_academictoolkit_bank_profile', 'contextid', $contextid, ['id' => $id]);
            $contexts[$contextid] = true;
        }

        foreach ($this->take_parked('qbat_blueprint') as $id => $questionid) {
            $blueprint = $DB->get_record('qbank_academictoolkit_blueprints', ['id' => $id]);
            $contextid = $this->context_of_question((int)$questionid);
            if (
                !$blueprint || !$contextid || $DB->record_exists_select(
                    'qbank_academictoolkit_blueprints',
                    'contextid = ? AND name = ? AND id <> ?',
                    [$contextid, $blueprint->name, $id]
                )
            ) {
                $DB->delete_records('qbank_academictoolkit_blueprints', ['id' => $id]);
                continue;
            }
            $rules = (array)json_decode((string)$blueprint->rulesjson, true);
            foreach ($rules as &$rule) {
                if (is_array($rule) && !empty($rule['categoryid'])) {
                    $rule['categoryid'] = (int)($this->get_mappingid('question_category', (int)$rule['categoryid']) ?: 0);
                }
            }
            unset($rule);
            // A backup file can be changed by hand, so its rules are checked like those of a form.
            [$rules] = \qbank_academictoolkit\manager\blueprint_assembler::clean_rules(
                $rules,
                \context::instance_by_id($contextid)
            );
            $DB->update_record('qbank_academictoolkit_blueprints', (object)['id' => $id, 'contextid' => $contextid,
                'rulesjson' => json_encode($rules)]);
            $contexts[$contextid] = true;
        }

        foreach (array_keys($contexts) as $contextid) {
            \qbank_academictoolkit\manager\profile_manager::purge($contextid);
            \qbank_academictoolkit\manager\coverage_manager::purge($contextid);
        }
    }
}
