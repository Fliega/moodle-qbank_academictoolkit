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

namespace qbank_academictoolkit\manager;

use qbank_academictoolkit\event\blueprint_created;
use qbank_academictoolkit\event\blueprint_deleted;
use qbank_academictoolkit\event\blueprint_updated;
use qbank_academictoolkit\event\exam_assembled;
use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Exam blueprints: rule storage, pool depth and assembly into a quiz.
 *
 * A rule selects ready questions of the bank by category, outcome, Bloom level and
 * cool-down, and asks for a number of them at a given mark. Assembly is deterministic:
 * least exposed first, then longest unused, then oldest entry. A question picked by one
 * rule is not offered to the next.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blueprint_assembler {
    /** @var int Upper limit of questions per rule. */
    public const MAX_COUNT = 200;

    /** @var int Upper limit of rules per blueprint. */
    public const MAX_RULES = 30;

    /**
     * Clean and validate rules.
     *
     * @param array $rules raw rules
     * @param \context $bankcontext
     * @return array [clean rules, errors] errors are ['rule' => index, 'field' => name, 'message' => string]
     */
    public static function clean_rules(array $rules, \context $bankcontext): array {
        global $DB;
        $clean = [];
        $errors = [];
        if (!$rules) {
            $errors[] = ['rule' => -1, 'field' => '', 'message' => get_string('blueprintnorules', toolkit::COMPONENT)];
        }
        if (count($rules) > self::MAX_RULES) {
            $errors[] = ['rule' => -1, 'field' => '', 'message' => get_string(
                'blueprinttoomanyrules',
                toolkit::COMPONENT,
                self::MAX_RULES
            )];
        }
        $default = (int)profile_manager::get_profile($bankcontext)->thresholds['cooldown_days'];
        // Each rule costs queries, so the surplus is not looked at.
        foreach (array_slice(array_values($rules), 0, self::MAX_RULES) as $i => $rule) {
            $rule = (array)$rule;
            $rule = array_filter($rule, 'is_scalar') + ['bloomlevels' => $rule['bloomlevels'] ?? []];
            $categoryid = (int)($rule['categoryid'] ?? 0);
            if ($categoryid && !$DB->record_exists('question_categories', ['id' => $categoryid, 'contextid' => $bankcontext->id])) {
                $errors[] = ['rule' => $i, 'field' => 'categoryid', 'message' => get_string(
                    'blueprintbadcategory',
                    toolkit::COMPONENT
                )];
                $categoryid = 0;
            }
            $count = (int)($rule['count'] ?? 0);
            if ($count < 1 || $count > self::MAX_COUNT) {
                $errors[] = ['rule' => $i, 'field' => 'count', 'message' => get_string(
                    'blueprintbadcount',
                    toolkit::COMPONENT,
                    self::MAX_COUNT
                )];
            }
            $mark = round((float)($rule['mark'] ?? 0), 2);
            if ($mark < 0 || $mark > 1000) {
                $errors[] = ['rule' => $i, 'field' => 'mark', 'message' => get_string('blueprintbadmark', toolkit::COMPONENT)];
            }
            $cooldown = isset($rule['cooldown_days']) && $rule['cooldown_days'] !== '' ? (int)$rule['cooldown_days'] : $default;
            if ($cooldown < 0 || $cooldown > 3650) {
                $errors[] = ['rule' => $i, 'field' => 'cooldown_days', 'message' => get_string(
                    'blueprintbadcooldown',
                    toolkit::COMPONENT
                )];
            }
            $blooms = array_values(array_intersect(
                array_map('intval', (array)($rule['bloomlevels'] ?? [])),
                toolkit::BLOOM_LEVELS
            ));
            $clean[] = [
                'label' => toolkit::clean_name((string)($rule['label'] ?? ''), 100),
                'categoryid' => $categoryid,
                'subcategories' => !empty($rule['subcategories']),
                'outcomecode' => toolkit::clean_outcome_code((string)($rule['outcomecode'] ?? '')),
                'bloomlevels' => $blooms,
                'count' => max(0, min(self::MAX_COUNT, $count)),
                'mark' => max(0, $mark),
                'cooldown_days' => max(0, min(3650, $cooldown)),
                'excludetriage' => !empty($rule['excludetriage']),
            ];
        }
        return [$clean, $errors];
    }

    /**
     * SQL selecting the eligible latest versions for a rule.
     *
     * @param array $rule clean rule
     * @param \context $bankcontext
     * @param int $quizid quiz whose questions are excluded (0 for none)
     * @param int[] $excludeentries entries taken by earlier rules
     * @param int|null $cooldowndays override of the rule cool-down
     * @return array [sql, params] selecting questionid, entryid ordered for picking
     */
    protected static function eligible_sql(
        array $rule,
        \context $bankcontext,
        int $quizid,
        array $excludeentries,
        ?int $cooldowndays = null
    ): array {
        global $DB;
        $params = [
            'contextid' => $bankcontext->id,
            'ready' => 'ready',
            'random' => 'random',
            'description' => 'description',
        ];
        $where = ['qc.contextid = :contextid', 'qv.status = :ready', 'q.parent = 0', 'q.qtype <> :random',
            'q.qtype <> :description',
            'qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)'];

        if ($rule['categoryid']) {
            $categories = [$rule['categoryid']];
            if ($rule['subcategories']) {
                $categories = question_categorylist($rule['categoryid']);
            }
            [$insql, $inparams] = $DB->get_in_or_equal($categories, SQL_PARAMS_NAMED, 'cat');
            $where[] = "qbe.questioncategoryid $insql";
            $params += $inparams;
        }
        if ($rule['outcomecode'] !== '') {
            $where[] = 'm.outcomecode = :outcomecode';
            $params['outcomecode'] = $rule['outcomecode'];
        }
        if ($rule['bloomlevels']) {
            [$insql, $inparams] = $DB->get_in_or_equal($rule['bloomlevels'], SQL_PARAMS_NAMED, 'bloom');
            $where[] = "m.bloomlevel $insql";
            $params += $inparams;
        }
        $cooldown = $cooldowndays ?? $rule['cooldown_days'];
        if ($cooldown > 0) {
            $where[] = '(m.lastexposedtime IS NULL OR m.lastexposedtime < :cooldowncut)';
            $params['cooldowncut'] = time() - $cooldown * DAYSECS;
        }
        if ($rule['excludetriage']) {
            $thresholds = profile_manager::get_profile($bankcontext)->thresholds;
            $where[] = '(p.id IS NULL OR p.attemptcount = 0 OR (
                            (p.discriminationindex IS NULL OR p.discriminationindex >= :mindisc)
                        AND (p.facilityindex IS NULL OR (p.facilityindex >= :flow AND p.facilityindex <= :fhigh))))';
            $params += ['mindisc' => $thresholds['min_discrimination'], 'flow' => $thresholds['facility_low'],
                'fhigh' => $thresholds['facility_high']];
        }
        if ($quizid) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM {question_references} qr JOIN {quiz_slots} qs ON qs.id = qr.itemid
                                     WHERE qr.component = :qrcomponent AND qr.questionarea = :qrarea
                                       AND qr.questionbankentryid = qbe.id AND qs.quizid = :quizid)';
            $params += ['qrcomponent' => 'mod_quiz', 'qrarea' => 'slot', 'quizid' => $quizid];
        }
        if ($excludeentries) {
            [$insql, $inparams] = $DB->get_in_or_equal($excludeentries, SQL_PARAMS_NAMED, 'ex', false);
            $where[] = "qbe.id $insql";
            $params += $inparams;
        }
        $sql = "SELECT q.id AS questionid, qbe.id AS entryid
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
             LEFT JOIN {qbank_academictoolkit_psychometrics} p ON p.questionbankentryid = qbe.id
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY COALESCE(m.exposurecount, 0) ASC, COALESCE(m.lastexposedtime, 0) ASC, qbe.id ASC";
        return [$sql, $params];
    }

    /**
     * Pool depth per rule, as shown by the live meter.
     *
     * @param array $rules clean rules
     * @param \context $bankcontext
     * @param int $quizid
     * @return array list per rule: requested, eligible, state (healthy|tight|short) and relaxdays/relaxeligible
     */
    public static function pool_depth(array $rules, \context $bankcontext, int $quizid = 0): array {
        global $DB;
        $result = [];
        foreach ($rules as $i => $rule) {
            [$sql, $params] = self::eligible_sql($rule, $bankcontext, $quizid, []);
            $eligible = $DB->count_records_sql("SELECT COUNT(1) FROM ($sql) pool", $params);
            $state = $eligible >= ceil($rule['count'] * 1.5) ? 'healthy' : ($eligible >= $rule['count'] ? 'tight' : 'short');
            $relaxdays = -1;
            $relaxeligible = 0;
            if ($state === 'short' && $rule['cooldown_days'] > 0) {
                // Suggest the longest shorter cool-down that fills the rule.
                foreach ([(int)floor($rule['cooldown_days'] / 2), 30, 0] as $days) {
                    if ($days >= $rule['cooldown_days']) {
                        continue;
                    }
                    [$sql2, $params2] = self::eligible_sql($rule, $bankcontext, $quizid, [], $days);
                    $count = $DB->count_records_sql("SELECT COUNT(1) FROM ($sql2) pool", $params2);
                    if ($count >= $rule['count']) {
                        $relaxdays = $days;
                        $relaxeligible = $count;
                        break;
                    }
                }
            }
            $result[] = [
                'index' => $i,
                'requested' => $rule['count'],
                'eligible' => $eligible,
                'state' => $state,
                'relaxdays' => $relaxdays,
                'relaxeligible' => $relaxeligible,
            ];
        }
        return $result;
    }

    /**
     * Add the questions of a blueprint to a quiz in one transaction.
     *
     * @param array $rules clean rules
     * @param \context $bankcontext
     * @param int $quizcmid target quiz course module
     * @return int number of questions added
     * @throws \moodle_exception when a rule cannot be filled or the quiz has attempts
     */
    public static function assemble(array $rules, \context $bankcontext, int $quizcmid): int {
        global $DB;
        $quizobj = \mod_quiz\quiz_settings::create_for_cmid($quizcmid);
        $quiz = $quizobj->get_quiz();
        $quizcontext = $quizobj->get_context();
        require_capability('mod/quiz:manage', $quizcontext);
        require_capability('moodle/question:useall', $bankcontext);
        if (!can_access_course($quizobj->get_course(), null, '', true)) {
            // A suspended enrolment leaves the role of the teacher in place.
            throw new \moodle_exception('errorquizaccess', toolkit::COMPONENT);
        }
        if (quiz_has_attempts($quiz->id)) {
            throw new \moodle_exception('errorquizhasattempts', toolkit::COMPONENT);
        }

        // Serialise assemblies into the same quiz; two teachers clicking at once must not interleave slots.
        $lock = \core\lock\lock_config::get_lock_factory('qbank_academictoolkit_assemble')
            ->get_lock('quiz' . $quiz->id, 10);
        if (!$lock) {
            throw new \moodle_exception('errorlocktimeout', toolkit::COMPONENT);
        }
        try {
            $picked = [];
            $plan = [];
            foreach ($rules as $i => $rule) {
                [$sql, $params] = self::eligible_sql($rule, $bankcontext, (int)$quiz->id, array_keys($picked));
                $rows = $DB->get_records_sql($sql, $params, 0, $rule['count']);
                if (count($rows) < $rule['count']) {
                    throw new \moodle_exception('errorpoolshort', toolkit::COMPONENT, '', [
                        'rule' => $i + 1, 'requested' => $rule['count'], 'eligible' => count($rows)]);
                }
                foreach ($rows as $row) {
                    $picked[(int)$row->entryid] = true;
                    $plan[] = [(int)$row->questionid, $rule['mark'] > 0 ? $rule['mark'] : null];
                }
            }

            $transaction = $DB->start_delegated_transaction();
            foreach ($plan as [$questionid, $mark]) {
                quiz_add_quiz_question($questionid, $quiz, 0, $mark);
            }
            quiz_delete_previews($quiz);
            $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }

        usage_radar::purge(array_keys($picked));
        exam_assembled::fire([
            'context' => $bankcontext,
            'other' => ['quizid' => (int)$quiz->id, 'count' => count($plan)],
        ]);
        return count($plan);
    }

    /**
     * Blueprints of a bank.
     *
     * @param \context $bankcontext
     * @return \stdClass[]
     */
    public static function get_blueprints(\context $bankcontext): array {
        global $DB;
        $records = $DB->get_records('qbank_academictoolkit_blueprints', ['contextid' => $bankcontext->id], 'name ASC');
        foreach ($records as $record) {
            $record->rules = (array)json_decode($record->rulesjson, true);
        }
        return $records;
    }

    /**
     * Save a blueprint.
     *
     * @param \context $bankcontext
     * @param int $id 0 for new
     * @param string $name
     * @param array $rules clean rules
     * @return int id
     */
    public static function save(\context $bankcontext, int $id, string $name, array $rules): int {
        global $DB;
        $name = toolkit::clean_name($name);
        if ($name === '') {
            throw new \moodle_exception('errorblueprintname', toolkit::COMPONENT);
        }
        $record = (object)[
            'contextid' => $bankcontext->id,
            'name' => $name,
            'rulesjson' => json_encode(array_values($rules)),
            'usermodified' => toolkit::actor(),
            'timemodified' => time(),
        ];
        if ($id) {
            $DB->get_record('qbank_academictoolkit_blueprints', ['id' => $id, 'contextid' => $bankcontext->id], 'id', MUST_EXIST);
            $record->id = $id;
            $DB->update_record('qbank_academictoolkit_blueprints', $record);
            blueprint_updated::fire(['context' => $bankcontext, 'objectid' => $id]);
            return $id;
        }
        $record->timecreated = $record->timemodified;
        $id = (int)$DB->insert_record('qbank_academictoolkit_blueprints', $record);
        blueprint_created::fire(['context' => $bankcontext, 'objectid' => $id]);
        return $id;
    }

    /**
     * Delete a blueprint. A second click finds nothing any more, which is no fault.
     *
     * @param \context $bankcontext
     * @param int $id
     */
    public static function delete(\context $bankcontext, int $id): void {
        global $DB;
        $record = $DB->get_record(
            'qbank_academictoolkit_blueprints',
            ['id' => $id]
        );
        if (!$record) {
            return;
        }
        if ((int)$record->contextid !== (int)$bankcontext->id) {
            throw new \moodle_exception('errorblueprintbank', toolkit::COMPONENT);
        }
        $DB->delete_records('qbank_academictoolkit_blueprints', ['id' => $id]);
        $event = blueprint_deleted::create(['context' => $bankcontext, 'objectid' => $id]);
        $event->add_record_snapshot('qbank_academictoolkit_blueprints', $record);
        $event->trigger();
    }
}
