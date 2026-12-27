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

use qbank_academictoolkit\event\outcomes_assigned;
use qbank_academictoolkit\local\toolkit;

/**
 * Learning outcome and Bloom mapping, core tag mirroring and the coverage matrix.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coverage_manager {
    /** @var string[] Stable English Bloom names used for mirrored tags (not localised on purpose). */
    public const BLOOM_TAGS = [1 => 'remember', 2 => 'understand', 3 => 'apply', 4 => 'analyze', 5 => 'evaluate', 6 => 'create'];

    /**
     * Assign an outcome code and/or Bloom level to entries and mirror both as core tags.
     *
     * @param \context $bankcontext context the entries belong to (checked)
     * @param int[] $entryids
     * @param string|null $outcomecode null leaves unchanged, '' clears
     * @param int|null $bloomlevel null leaves unchanged, 0 clears
     * @return int entries changed
     */
    public static function assign(\context $bankcontext, array $entryids, ?string $outcomecode, ?int $bloomlevel): int {
        global $DB;
        $entryids = array_values(array_unique(array_map('intval', $entryids)));
        if (!$entryids || ($outcomecode === null && $bloomlevel === null)) {
            return 0;
        }
        if ($bloomlevel !== null && $bloomlevel !== 0 && !in_array($bloomlevel, toolkit::BLOOM_LEVELS, true)) {
            throw new \moodle_exception('errorbloomlevel', toolkit::COMPONENT);
        }
        if ($outcomecode !== null) {
            $outcomecode = toolkit::clean_outcome_code($outcomecode);
        }
        $latest = self::latest_questions($entryids, (int)$bankcontext->id);
        $metas = entry_meta::get_many(array_keys($latest));
        $transaction = $DB->start_delegated_transaction();
        foreach ($latest as $entryid => $questionid) {
            $meta = $metas[$entryid];
            $fields = [];
            if ($outcomecode !== null) {
                $fields['outcomecode'] = $outcomecode === '' ? null : $outcomecode;
            }
            if ($bloomlevel !== null) {
                $fields['bloomlevel'] = $bloomlevel === 0 ? null : $bloomlevel;
            }
            entry_meta::update($entryid, $fields);
            self::sync_tags(
                $questionid,
                $bankcontext,
                $meta->outcomecode,
                $meta->bloomlevel,
                array_key_exists('outcomecode', $fields) ? $fields['outcomecode'] : $meta->outcomecode,
                array_key_exists('bloomlevel', $fields) ? $fields['bloomlevel'] : $meta->bloomlevel
            );
        }
        $transaction->allow_commit();
        self::purge((int)$bankcontext->id);
        if ($latest) {
            outcomes_assigned::fire(['context' => $bankcontext, 'other' => ['count' => count($latest)]]);
        }
        return count($latest);
    }

    /**
     * Latest question version of each entry, limited to entries of the bank context.
     *
     * @param int[] $entryids
     * @param int $contextid
     * @return array entryid => questionid
     */
    public static function latest_questions(array $entryids, int $contextid): array {
        global $DB;
        if (!$entryids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($entryids, SQL_PARAMS_NAMED);
        $params['contextid'] = $contextid;
        $sql = "SELECT qbe.id, qv.questionid
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                 WHERE qbe.id $insql AND qc.contextid = :contextid
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)";
        $result = [];
        foreach ($DB->get_records_sql_menu($sql, $params) as $entryid => $questionid) {
            $result[(int)$entryid] = (int)$questionid;
        }
        return $result;
    }

    /**
     * Mirror outcome and Bloom level as core tags on a question version.
     *
     * Only tags this plugin owns (the previous code and bloom-* names) are removed,
     * so tags set by people stay untouched.
     *
     * @param int $questionid
     * @param \context $context
     * @param string|null $oldcode
     * @param int|null $oldbloom
     * @param string|null $newcode
     * @param int|null $newbloom
     */
    public static function sync_tags(
        int $questionid,
        \context $context,
        ?string $oldcode,
        ?int $oldbloom,
        ?string $newcode,
        ?int $newbloom
    ): void {
        if (!\core_tag_tag::is_enabled('core_question', 'question')) {
            return;
        }
        $remove = [];
        if ($oldcode && $oldcode !== $newcode) {
            $remove[] = $oldcode;
        }
        if ($oldbloom && $oldbloom !== $newbloom) {
            $remove[] = toolkit::BLOOM_TAG_PREFIX . self::BLOOM_TAGS[$oldbloom];
        }
        foreach ($remove as $tag) {
            \core_tag_tag::remove_item_tag('core_question', 'question', $questionid, $tag);
        }
        if ($newcode) {
            \core_tag_tag::add_item_tag('core_question', 'question', $questionid, $context, $newcode);
        }
        if ($newbloom) {
            \core_tag_tag::add_item_tag(
                'core_question',
                'question',
                $questionid,
                $context,
                toolkit::BLOOM_TAG_PREFIX . self::BLOOM_TAGS[$newbloom]
            );
        }
    }

    /**
     * Coverage matrix of a bank: outcome rows by Bloom columns.
     *
     * @param \context $bankcontext
     * @return array rows, untagged, total, target, covered (share of cells at target), outcomecovered,
     *               higherorder (share of mapped questions at Apply or above) and gaps (empty cells)
     */
    public static function matrix(\context $bankcontext): array {
        global $DB;
        $cache = \cache::make(toolkit::COMPONENT, 'coverage');
        $counts = $cache->get($bankcontext->id);
        if ($counts === false) {
            $cell = $DB->sql_concat_join("'|'", ["COALESCE(m.outcomecode, '')", 'COALESCE(m.bloomlevel, 0)']);
            $sql = "SELECT $cell AS cell,
                           COUNT(1) AS total
                      FROM {question_bank_entries} qbe
                      JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                      JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                      JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
                 LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
                     WHERE qc.contextid = :contextid AND qv.status <> :hidden
                       AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
                  GROUP BY m.outcomecode, m.bloomlevel";
            $counts = $DB->get_records_sql_menu($sql, ['contextid' => $bankcontext->id, 'hidden' => 'hidden']);
            $cache->set($bankcontext->id, $counts);
        }

        $profile = profile_manager::get_profile($bankcontext);
        $target = max(1, (int)$profile->thresholds['lo_target']);
        $outcomes = $profile->outcomes;
        $grid = [];
        $untagged = 0;
        $total = 0;
        foreach ($counts as $cell => $count) {
            [$code, $bloom] = explode('|', $cell);
            $total += (int)$count;
            if ($code === '') {
                $untagged += (int)$count;
                continue;
            }
            $outcomes[$code] ??= '';
            $grid[$code][(int)$bloom] = ($grid[$code][(int)$bloom] ?? 0) + (int)$count;
        }
        ksort($outcomes, SORT_NATURAL);

        $rows = [];
        $cellsmet = 0;
        $cellstotal = 0;
        $gaps = 0;
        $mapped = 0;
        $higherorder = 0;
        foreach ($outcomes as $code => $description) {
            $cells = [];
            $rowmet = 0;
            foreach (toolkit::BLOOM_LEVELS as $level) {
                $count = $grid[$code][$level] ?? 0;
                $state = $count === 0 ? 'empty' : ($count < $target ? 'low' : 'met');
                $cells[] = ['bloom' => $level, 'count' => $count, 'target' => $target, 'state' => $state,
                    'bloomname' => toolkit::bloom_name($level),
                    'statelabel' => get_string('cellstate_' . $state, toolkit::COMPONENT)];
                $cellstotal++;
                $rowmet += $state === 'met' ? 1 : 0;
                $gaps += $state === 'empty' ? 1 : 0;
                $mapped += $count;
                // Apply and above count as higher-order thinking.
                $higherorder += $level >= 3 ? $count : 0;
            }
            $cellsmet += $rowmet;
            $levels = count(toolkit::BLOOM_LEVELS);
            // A row is met when every level reaches the target, partial when at least half do.
            $status = $rowmet === $levels ? 'met' : ($rowmet * 2 >= $levels ? 'partial' : 'gap');
            $rows[] = [
                'code' => $code,
                'description' => $description,
                'cells' => $cells,
                'nobloom' => $grid[$code][0] ?? 0,
                'rowtotal' => array_sum($grid[$code] ?? []),
                'rowtarget' => $target * $levels,
                'status' => $status,
                'statuslabel' => get_string('rowstatus_' . $status, toolkit::COMPONENT),
                'statusstyle' => ['met' => 'success', 'partial' => 'warning', 'gap' => 'danger'][$status],
            ];
        }
        return [
            'rows' => $rows,
            'untagged' => $untagged,
            'total' => $total,
            'target' => $target,
            'covered' => $cellstotal ? round(100 * $cellsmet / $cellstotal, 1) : 0.0,
            'outcomecovered' => self::outcome_coverage($rows),
            'higherorder' => $mapped ? round(100 * $higherorder / $mapped, 1) : 0.0,
            'gaps' => $gaps,
        ];
    }

    /**
     * Share of outcomes with at least one question, in percent.
     *
     * @param array $rows matrix rows
     * @return float
     */
    protected static function outcome_coverage(array $rows): float {
        if (!$rows) {
            return 0.0;
        }
        $covered = count(array_filter($rows, fn($r) => $r['rowtotal'] > 0));
        return round(100 * $covered / count($rows), 1);
    }

    /**
     * Rows for the accreditation audit: every mapped question with its outcome and level.
     *
     * As in the question bank, only questions that the current user may see: all, or their own.
     *
     * @param \context $bankcontext
     * @return \moodle_recordset|null null when the user may not see any question
     */
    public static function audit_recordset(\context $bankcontext): ?\moodle_recordset {
        global $DB, $USER;
        $params = ['contextid' => $bankcontext->id, 'hidden' => 'hidden'];
        $own = '';
        if (!has_capability('moodle/question:viewall', $bankcontext)) {
            if (!has_capability('moodle/question:viewmine', $bankcontext)) {
                return null;
            }
            $own = 'AND q.createdby = :userid';
            $params['userid'] = $USER->id;
        }
        $sql = "SELECT q.id, q.name, qbe.idnumber, qv.version, qv.status, m.outcomecode, m.bloomlevel, qc.name AS category
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
                  JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
                 WHERE qc.contextid = :contextid AND m.outcomecode IS NOT NULL AND qv.status <> :hidden
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)
                       $own
              ORDER BY m.outcomecode, m.bloomlevel, q.name";
        return $DB->get_recordset_sql($sql, $params);
    }

    /**
     * Drop the cached matrix of a bank.
     *
     * @param int $contextid
     */
    public static function purge(int $contextid): void {
        \cache::make(toolkit::COMPONENT, 'coverage')->delete($contextid);
    }
}
