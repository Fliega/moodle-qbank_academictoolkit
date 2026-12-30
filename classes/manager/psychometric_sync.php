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

use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Aggregates core quiz statistics into one record per question bank entry.
 *
 * Source data are the item statistics core keeps in question_statistics and
 * question_response_analysis (written by the quiz statistics report and by core's
 * recalculation task after attempts are submitted). Values from every version and
 * every quiz are combined, weighted by the number of attempts behind them, so the
 * figures survive question edits.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class psychometric_sync {
    /** @var string Key of all responses that are no answer of the question. Normalised texts have no capital letters. */
    public const OTHER = 'OTHER';

    /**
     * Synchronise entries whose statistics changed since the last run.
     *
     * @param int|null $since only statistics newer than this; null uses the stored watermark
     * @param int[]|null $entryids limit to these entries
     * @return int number of entries updated
     */
    public static function sync(?int $since = null, ?array $entryids = null): int {
        global $DB;
        $since ??= (int)get_config(toolkit::COMPONENT, 'lastpsychosync');
        $started = time();

        $params = ['since' => $since];
        $where = 'qs.timemodified > :since';
        if ($entryids !== null) {
            if (!$entryids) {
                return 0;
            }
            [$insql, $inparams] = $DB->get_in_or_equal(array_map('intval', $entryids), SQL_PARAMS_NAMED);
            $where .= " AND qv.questionbankentryid $insql";
            $params += $inparams;
        }
        $changed = $DB->get_fieldset_sql("SELECT DISTINCT qv.questionbankentryid
                                            FROM {question_statistics} qs
                                            JOIN {question_versions} qv ON qv.questionid = qs.questionid
                                           WHERE $where", $params);
        // The report can store responses later than the other statistics.
        $changed = array_merge($changed, $DB->get_fieldset_sql("SELECT DISTINCT qv.questionbankentryid
                                                                  FROM {question_response_analysis} qs
                                                                  JOIN {question_versions} qv ON qv.questionid = qs.questionid
                                                                 WHERE $where", $params));
        $count = 0;
        foreach (array_chunk(array_unique(array_map('intval', $changed)), 500) as $chunk) {
            $count += self::recompute($chunk);
        }
        if ($entryids === null) {
            set_config('lastpsychosync', $started, toolkit::COMPONENT);
        }
        return $count;
    }

    /**
     * Recompute the aggregate of the given entries from all available statistics.
     *
     * @param int[] $entryids
     * @return int entries written
     */
    public static function recompute(array $entryids): int {
        global $DB;
        if (!$entryids) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($entryids, SQL_PARAMS_NAMED);

        // Latest calculation per quiz statistics hash, slot and version; older rows of the same
        // hash are superseded by recalculations.
        $sql = "SELECT qs.id, qv.questionbankentryid, qs.hashcode, qs.questionid, qs.slot, qs.s, qs.facility,
                       qs.discriminationindex, qs.discriminativeefficiency, qs.timemodified
                  FROM {question_statistics} qs
                  JOIN {question_versions} qv ON qv.questionid = qs.questionid
                 WHERE qv.questionbankentryid $insql
                   AND qs.slot IS NOT NULL AND qs.subquestion = 0 AND qs.variant IS NULL AND qs.s > 0
              ORDER BY qs.timemodified DESC";
        $latest = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $key = $row->hashcode . '/' . $row->questionid . '/' . $row->slot;
            $latest[$key] ??= $row;
        }
        $rs->close();

        $agg = [];
        foreach ($latest as $row) {
            $entryid = (int)$row->questionbankentryid;
            $agg[$entryid] ??= ['s' => 0, 'f' => [0, 0], 'd' => [0, 0], 'e' => [0, 0]];
            $s = (int)$row->s;
            $agg[$entryid]['s'] += $s;
            foreach (['f' => 'facility', 'd' => 'discriminationindex', 'e' => 'discriminativeefficiency'] as $k => $field) {
                if ($row->$field !== null) {
                    $agg[$entryid][$k][0] += $s * (float)$row->$field;
                    $agg[$entryid][$k][1] += $s;
                }
            }
        }

        $distractors = self::distractors($entryids);
        $now = time();
        $existing = $DB->get_records_select_menu(
            'qbank_academictoolkit_psychometrics',
            "questionbankentryid $insql",
            $params,
            '',
            'questionbankentryid, id'
        );
        foreach ($agg as $entryid => $a) {
            $record = (object)[
                'questionbankentryid' => $entryid,
                'attemptcount' => $a['s'],
                // Core keeps facility as a fraction and the two discrimination figures as percentages.
                'facilityindex' => $a['f'][1] ? round(100 * $a['f'][0] / $a['f'][1], 2) : null,
                'discriminationindex' => $a['d'][1] ? round($a['d'][0] / $a['d'][1] / 100, 4) : null,
                'discriminativeeff' => $a['e'][1] ? round($a['e'][0] / $a['e'][1], 2) : null,
                'distractorjson' => isset($distractors[$entryid]) ? json_encode($distractors[$entryid]) : null,
                'timemodified' => $now,
            ];
            if (isset($existing[$entryid])) {
                $record->id = $existing[$entryid];
                $DB->update_record('qbank_academictoolkit_psychometrics', $record);
            } else {
                $DB->insert_record('qbank_academictoolkit_psychometrics', $record);
            }
        }
        return count($agg);
    }

    /**
     * Figures of the answers of a question from the stored response counts.
     *
     * Counts stored before version 1.0.3 have keys that end at the first "<". They are used when they belong to one answer
     * only. When several answers share such a key, nobody can tell which one was chosen, and the figure is unknown.
     *
     * @param array $distractors stored counts, keyed by normalised text
     * @param \stdClass[] $answers answers of the question, keyed by id
     * @return array answer id => ['known' => bool, 'pct' => float|null], without a figure when nobody chose the answer
     */
    public static function answer_figures(array $distractors, array $answers): array {
        $keys = [];
        $oldkeys = [];
        foreach ($answers as $id => $answer) {
            $plain = html_to_text((string)$answer->answer, 0, false);
            $keys[$id] = duplicate_detector::normalise($plain);
            $oldkeys[$id] = duplicate_detector::normalise(strip_tags($plain));
        }
        $shared = array_count_values($oldkeys);
        $figures = [];
        foreach ($keys as $id => $key) {
            $old = $oldkeys[$id];
            $isold = !isset($distractors[$key]) && $old !== $key && isset($distractors[$old]);
            $entry = $distractors[$isold ? $old : $key] ?? null;
            $known = (bool)$distractors && (!$isold || $shared[$old] === 1);
            $figures[$id] = ['known' => $known, 'pct' => $known && $entry ? (float)$entry['pct'] : null];
        }
        return $figures;
    }

    /**
     * Response counts per normalised answer text.
     *
     * Keyed by text rather than answer id because ids change with every question version. What learners typed is not kept:
     * responses that are no answer of the question are counted together. The figures cover the last try of everybody who has
     * answered. The recalculation task of core stores all tries only: without a second try they are the last ones, and without
     * people who have not answered. With a second try, the last ones cannot be told, so these counts are left out.
     *
     * @param int[] $entryids
     * @return array entryid => [normalised text or OTHER => ['count' => int, 'pct' => float]]
     */
    protected static function distractors(array $entryids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($entryids, SQL_PARAMS_NAMED);
        $where = "FROM {question_response_analysis} ra
                  JOIN {question_response_count} rc ON rc.analysisid = ra.id
                  JOIN {question_versions} qv ON qv.questionid = ra.questionid
                 WHERE qv.questionbankentryid $insql AND ra.aid IS NOT NULL";
        $usable = [];
        $rs = $DB->get_recordset_sql("SELECT ra.hashcode, ra.questionid, ra.whichtries, MAX(rc.try) AS tries $where
                                    GROUP BY ra.hashcode, ra.questionid, ra.whichtries", $params);
        foreach ($rs as $row) {
            $key = "$row->hashcode/$row->questionid";
            if ($row->whichtries === \question_attempt::LAST_TRY) {
                $usable[$key] = $row->whichtries;
            } else if ($row->whichtries === \question_attempt::ALL_TRIES && (int)$row->tries === 1) {
                $usable[$key] ??= $row->whichtries;
            }
        }
        $rs->close();
        $sql = "SELECT ra.id, qv.questionbankentryid, ra.questionid, ra.whichtries, ra.response, ra.hashcode, ra.variant, ra.subqid,
                       ra.timemodified, rc.rcount
                       $where
              ORDER BY ra.timemodified DESC";
        $answers = self::answer_keys($entryids);
        $seen = [];
        $result = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            if (($usable["$row->hashcode/$row->questionid"] ?? '') !== $row->whichtries) {
                continue;
            }
            $entryid = (int)$row->questionbankentryid;
            $text = duplicate_detector::normalise((string)$row->response);
            // One count per hash and response: newer recalculations replace older ones.
            $key = implode("/", [$entryid, $row->hashcode, $row->variant, $row->subqid, $row->response]);
            if (isset($seen[$key]) || $text === '') {
                continue;
            }
            $seen[$key] = true;
            $text = isset($answers[$entryid][$text]) ? $text : self::OTHER;
            $result[$entryid][$text] ??= ['count' => 0, 'pct' => 0.0];
            $result[$entryid][$text]['count'] += (int)$row->rcount;
        }
        $rs->close();
        return array_map(self::with_shares(...), $result);
    }

    /**
     * Adds the percentages to response counts.
     *
     * @param array $counts
     * @return array
     */
    protected static function with_shares(array $counts): array {
        $total = array_sum(array_column($counts, 'count'));
        foreach ($counts as $text => $entry) {
            $counts[$text]['pct'] = $total ? round(100 * $entry['count'] / $total, 1) : 0.0;
        }
        return $counts;
    }

    /**
     * Normalised texts of the answers of all versions of some entries.
     *
     * @param int[] $entryids
     * @param bool $old also the keys used before version 1.0.3, which end at the first "<"
     * @return array entryid => [normalised text => true]
     */
    protected static function answer_keys(array $entryids, bool $old = false): array {
        global $DB;
        if (!$entryids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($entryids, SQL_PARAMS_NAMED);
        $rs = $DB->get_recordset_sql("SELECT a.id, a.answer, qv.questionbankentryid
                                        FROM {question_answers} a
                                        JOIN {question_versions} qv ON qv.questionid = a.question
                                       WHERE qv.questionbankentryid $insql", $params);
        $keys = [];
        foreach ($rs as $row) {
            $plain = html_to_text((string)$row->answer, 0, false);
            $keys[(int)$row->questionbankentryid][duplicate_detector::normalise($plain)] = true;
            if ($old) {
                $keys[(int)$row->questionbankentryid][duplicate_detector::normalise(strip_tags($plain))] = true;
            }
        }
        $rs->close();
        return $keys;
    }

    /**
     * Removes what learners typed from stored response counts, as saved by versions before 1.0.3 and found in their backups.
     *
     * @param int[]|null $ids rows of the statistics table, null for all
     */
    public static function forget_typed_responses(?array $ids = null): void {
        global $DB;
        $table = 'qbank_academictoolkit_psychometrics';
        $ids ??= $DB->get_fieldset_select($table, 'id', 'distractorjson IS NOT NULL');
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $DB->get_records_list($table, 'id', $chunk, '', 'id, questionbankentryid, distractorjson');
            $answers = self::answer_keys(array_column($rows, 'questionbankentryid'), true);
            foreach ($rows as $row) {
                $counts = [];
                foreach ((array)json_decode((string)$row->distractorjson, true) as $text => $entry) {
                    $key = isset($answers[$row->questionbankentryid][$text]) ? $text : self::OTHER;
                    $counts[$key] = ['count' => ($counts[$key]['count'] ?? 0) + (int)($entry['count'] ?? 0), 'pct' => 0.0];
                }
                $json = $counts ? json_encode(self::with_shares($counts)) : null;
                if ($json !== $row->distractorjson) {
                    $DB->set_field($table, 'distractorjson', $json, ['id' => $row->id]);
                }
            }
        }
    }

    /**
     * Statistics for many entries.
     *
     * @param int[] $entryids
     * @return \stdClass[] keyed by entry id
     */
    public static function get_many(array $entryids): array {
        global $DB;
        $result = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $entryids))), 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rows = $DB->get_records_select('qbank_academictoolkit_psychometrics', "questionbankentryid $insql", $params);
            foreach ($rows as $row) {
                $result[(int)$row->questionbankentryid] = $row;
            }
        }
        return $result;
    }

    /**
     * Whether an item needs triage under the bank thresholds.
     *
     * @param \stdClass|null $stats
     * @param array $thresholds
     * @return bool
     */
    public static function needs_triage(?\stdClass $stats, array $thresholds): bool {
        if (!$stats || (int)$stats->attemptcount === 0) {
            return false;
        }
        if ($stats->discriminationindex !== null && (float)$stats->discriminationindex < $thresholds['min_discrimination']) {
            return true;
        }
        if ($stats->facilityindex !== null) {
            $f = (float)$stats->facilityindex;
            return $f < $thresholds['facility_low'] || $f > $thresholds['facility_high'];
        }
        return false;
    }
}
