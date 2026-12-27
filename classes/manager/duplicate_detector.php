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

/**
 * Normalised text hashing and word-shingle Jaccard similarity.
 *
 * Exact duplicates are found through the indexed texthash column; near duplicates are
 * scored with three-word shingles, which tolerates changed numbers and small rewording.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duplicate_detector {
    /** @var int Upper bound of candidates compared per item, to keep imports fast on large banks. */
    public const MAX_CANDIDATES = 2000;

    /**
     * Lower case, no markup, no punctuation, single spaces.
     *
     * @param string $text plain text or HTML
     * @return string
     */
    public static function normalise(string $text): string {
        // Plain text such as "p<0.05" or "n < 30" has no tag there, but strip_tags() would cut the rest of the text.
        $text = preg_replace('~<(?![a-z/!?])~i', '&lt;', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $text = \core_text::strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * SHA-256 of the normalised text, or null for empty text.
     *
     * @param string $html
     * @return string|null
     */
    public static function hash(string $html): ?string {
        $norm = self::normalise($html);
        return $norm === '' ? null : hash('sha256', $norm);
    }

    /**
     * Word shingles of a text.
     *
     * @param string $text
     * @param int $size words per shingle
     * @return array shingle => true
     */
    public static function shingles(string $text, int $size = 3): array {
        $words = explode(' ', self::normalise($text));
        $words = array_values(array_filter($words, fn($w) => $w !== ''));
        if (count($words) <= $size) {
            return $words ? [implode(' ', $words) => true] : [];
        }
        $result = [];
        for ($i = 0; $i <= count($words) - $size; $i++) {
            $result[implode(' ', array_slice($words, $i, $size))] = true;
        }
        return $result;
    }

    /**
     * Jaccard similarity of two texts, 0 to 1.
     *
     * @param string $a
     * @param string $b
     * @return float
     */
    public static function similarity(string $a, string $b): float {
        return self::overlap(self::shingles($a), self::shingles($b));
    }

    /**
     * Jaccard similarity of two sets of shingles, 0 to 1.
     *
     * @param array $sa shingle => true
     * @param array $sb shingle => true
     * @return float
     */
    protected static function overlap(array $sa, array $sb): float {
        if (!$sa || !$sb) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($sa, $sb));
        $union = count($sa + $sb);
        return $union ? $intersection / $union : 0.0;
    }

    /**
     * Find existing questions in a set of contexts that resemble a text.
     *
     * Only the latest version of each entry is compared.
     *
     * @param string $text candidate question text
     * @param int[] $contextids contexts to search
     * @param float $threshold 0 to 1
     * @return array list of ['questionid', 'name', 'similarity'] sorted by similarity
     */
    public static function find_similar(string $text, array $contextids, float $threshold): array {
        return self::find_similar_many([$text], $contextids, $threshold)[0];
    }

    /**
     * Find existing questions that resemble each of several texts, reading the bank only once.
     *
     * @param string[] $texts candidate question texts
     * @param int[] $contextids contexts to search
     * @param float $threshold 0 to 1
     * @return array[] for each key of $texts a list as in {@see find_similar()}
     */
    public static function find_similar_many(array $texts, array $contextids, float $threshold): array {
        global $DB;
        $found = array_fill_keys(array_keys($texts), []);
        $hashes = array_filter(array_map(fn($text) => self::hash((string)$text), $texts), fn($hash) => $hash !== null);
        if (!$contextids || !$hashes) {
            return $found;
        }
        $shingles = array_map(fn($text) => self::shingles((string)$text), array_intersect_key($texts, $hashes));
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $sql = "SELECT q.id, q.name, q.questiontext, m.texthash
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
                 WHERE qc.contextid $insql
                   AND q.parent = 0
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v
                                      WHERE v.questionbankentryid = qbe.id)";
        $compare = function (\stdClass $row) use (&$found, $hashes, $shingles, $threshold): void {
            $words = null;
            foreach ($hashes as $key => $hash) {
                if ($row->texthash === $hash) {
                    $score = 1.0;
                } else {
                    $words ??= self::shingles((string)$row->questiontext);
                    $score = self::overlap($shingles[$key], $words);
                }
                if ($score >= $threshold) {
                    $found[$key][(int)$row->id] = [
                        'questionid' => (int)$row->id, 'name' => $row->name, 'similarity' => round($score * 100),
                    ];
                }
            }
        };
        // The newest questions, then those with exactly the same text however old they are.
        $rs = $DB->get_recordset_sql("$sql ORDER BY q.id DESC", $params, 0, self::MAX_CANDIDATES);
        foreach ($rs as $row) {
            $compare($row);
        }
        $rs->close();
        foreach (array_chunk(array_unique($hashes), 500) as $chunk) {
            [$hashsql, $hashparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'hash');
            foreach ($DB->get_records_sql("$sql AND m.texthash $hashsql", $params + $hashparams) as $row) {
                $compare($row);
            }
        }
        foreach ($found as &$list) {
            usort($list, fn($a, $b) => $b['similarity'] <=> $a['similarity']);
        }
        return $found;
    }
}
