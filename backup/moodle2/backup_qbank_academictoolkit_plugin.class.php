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
 * Backup of Academic Toolkit data, attached to each question.
 *
 * Entry data (outcome, Bloom level, lint result, exposure, statistics, reviews) belongs to
 * the question bank entry, so it is written once, under the latest version of each entry.
 * Bank-level data (purpose profile and blueprints) has no hook of its own: it is written
 * under the lowest question id of the bank, which every backup of the bank contains.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qbank_academictoolkit_plugin extends backup_qbank_plugin {
    /**
     * Define the structure under each question.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $latest = "qv.questionid = :questionid
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v
                                      WHERE v.questionbankentryid = qv.questionbankentryid)";

        $meta = new backup_nested_element('entrymeta', ['id'], ['outcomecode', 'bloomlevel', 'variantparentid',
            'revieweruserid', 'lintstatus', 'lintissuesjson', 'texthash', 'lastexposedtime', 'exposurecount', 'timemodified']);
        $wrapper->add_child($meta);
        $meta->set_source_sql("SELECT m.*
                                 FROM {qbank_academictoolkit_entry_meta} m
                                 JOIN {question_versions} qv ON qv.questionbankentryid = m.questionbankentryid
                                WHERE $latest", ['questionid' => backup::VAR_PARENTID]);
        $meta->annotate_ids('user', 'revieweruserid');

        $stats = new backup_nested_element('psychometrics', ['id'], ['attemptcount', 'facilityindex', 'discriminationindex',
            'discriminativeeff', 'distractorjson', 'timemodified']);
        $wrapper->add_child($stats);
        $stats->set_source_sql("SELECT p.*
                                  FROM {qbank_academictoolkit_psychometrics} p
                                  JOIN {question_versions} qv ON qv.questionbankentryid = p.questionbankentryid
                                 WHERE $latest", ['questionid' => backup::VAR_PARENTID]);

        $userinfo = $this->get_setting_value('users');
        $reviews = new backup_nested_element('reviews');
        $review = new backup_nested_element('review', ['id'], ['userid', 'decision', 'reviewcomment', 'timecreated']);
        $wrapper->add_child($reviews);
        $reviews->add_child($review);
        if ($userinfo) {
            $review->set_source_sql("SELECT r.id, r.userid, r.decision, r.reviewcomment, r.timecreated
                                       FROM {qbank_academictoolkit_review} r
                                       JOIN {question_versions} qv ON qv.questionbankentryid = r.questionbankentryid
                                      WHERE $latest
                                   ORDER BY r.id", ['questionid' => backup::VAR_PARENTID]);
            $review->annotate_ids('user', 'userid');
        }

        // Bank level data, once per bank.
        $firstinbank = "SELECT MIN(q2.id)
                          FROM {question} q2
                          JOIN {question_versions} qv2 ON qv2.questionid = q2.id
                          JOIN {question_bank_entries} qbe2 ON qbe2.id = qv2.questionbankentryid
                          JOIN {question_categories} qc2 ON qc2.id = qbe2.questioncategoryid
                         WHERE qc2.contextid = qc.contextid";
        $bankof = "FROM {question_versions} qv
                   JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                   JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid";

        $profile = new backup_nested_element('bankprofile', ['id'], ['purpose', 'configjson', 'lockedbyadmin', 'timemodified']);
        $wrapper->add_child($profile);
        $profile->set_source_sql(
            "SELECT bp.id, bp.purpose, bp.configjson, bp.lockedbyadmin, bp.timemodified
                                    $bankof
                                    JOIN {qbank_academictoolkit_bank_profile} bp ON bp.contextid = qc.contextid
                                   WHERE qv.questionid = :questionid AND qv.questionid = ($firstinbank)",
            ['questionid' => backup::VAR_PARENTID]
        );

        $blueprints = new backup_nested_element('blueprints');
        $blueprint = new backup_nested_element('blueprint', ['id'], ['name', 'rulesjson', 'timecreated', 'timemodified']);
        $wrapper->add_child($blueprints);
        $blueprints->add_child($blueprint);
        $blueprint->set_source_sql("SELECT b.id, b.name, b.rulesjson, b.timecreated, b.timemodified
                                      $bankof
                                      JOIN {qbank_academictoolkit_blueprints} b ON b.contextid = qc.contextid
                                     WHERE qv.questionid = :questionid AND qv.questionid = ($firstinbank)
                                  ORDER BY b.id", ['questionid' => backup::VAR_PARENTID]);
        return $plugin;
    }
}
