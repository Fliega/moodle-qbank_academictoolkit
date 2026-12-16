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
 * Data generator of the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qbank_academictoolkit_generator extends component_generator_base {
    /**
     * Set metadata of a question's bank entry.
     *
     * @param int $questionid any version of the entry
     * @param array $fields metadata fields
     * @return stdClass stored metadata
     */
    public function set_entry_meta(int $questionid, array $fields): stdClass {
        global $DB;
        $entryid = (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $questionid], MUST_EXIST);
        return \qbank_academictoolkit\manager\entry_meta::update($entryid, $fields);
    }

    /**
     * Store item statistics of a question's bank entry.
     *
     * @param int $questionid
     * @param array $fields attemptcount, facilityindex, discriminationindex...
     */
    public function set_psychometrics(int $questionid, array $fields): void {
        global $DB;
        $entryid = (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $questionid], MUST_EXIST);
        $record = (object)($fields + [
            'questionbankentryid' => $entryid,
            'attemptcount' => 100,
            'facilityindex' => 50,
            'discriminationindex' => 0.3,
            'discriminativeeff' => 40,
            'distractorjson' => null,
            'timemodified' => time(),
        ]);
        if ($id = $DB->get_field('qbank_academictoolkit_psychometrics', 'id', ['questionbankentryid' => $entryid])) {
            $record->id = $id;
            $DB->update_record('qbank_academictoolkit_psychometrics', $record);
        } else {
            $DB->insert_record('qbank_academictoolkit_psychometrics', $record);
        }
    }

    /**
     * Create a blueprint.
     *
     * @param array $record contextid, name, rules
     * @return int id
     */
    public function create_blueprint(array $record): int {
        $context = \context::instance_by_id($record['contextid']);
        [$rules] = \qbank_academictoolkit\manager\blueprint_assembler::clean_rules(
            $record['rules'] ?? [['count' => 1]],
            $context
        );
        return \qbank_academictoolkit\manager\blueprint_assembler::save($context, 0, $record['name'] ?? 'Blueprint', $rules);
    }

    /**
     * Create a policy preset, optionally assigned to a category.
     *
     * @param array $record name, purpose, thresholds..., categoryid, locked
     * @return int id
     */
    public function create_policy(array $record): int {
        $id = \qbank_academictoolkit\manager\policy_manager::save_policy((object)($record + ['name' => 'Policy']));
        if (!empty($record['categoryid'])) {
            \qbank_academictoolkit\manager\policy_manager::assign((int)$record['categoryid'], $id, !empty($record['locked']));
        }
        return $id;
    }
}
