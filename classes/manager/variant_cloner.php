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

use qbank_academictoolkit\event\variants_created;
use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

/**
 * Mints native question variants from a base question and a table of parameter values.
 *
 * Every {{name}} token in any text of the question (prompt, answers, feedback, hints,
 * type-specific options) is replaced by the row value. The result goes through the
 * standard Moodle XML import, so each variant is saved by its own question type exactly
 * as if a teacher had imported it; nothing type-specific lives in this plugin.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class variant_cloner {
    /** @var string Token pattern: {{name}} with letters, digits and underscores. */
    public const TOKEN_PATTERN = '/\{\{\s*([A-Za-z][A-Za-z0-9_]{0,31})\s*\}\}/';

    /** @var int Default maximum rows per run. */
    public const DEFAULT_MAX_ROWS = 100;

    /**
     * Token names used anywhere in the question data, in order of appearance.
     *
     * @param mixed $data question data (object, array or scalar)
     * @return string[]
     */
    public static function find_tokens($data): array {
        $found = [];
        self::walk($data, function (string $value) use (&$found) {
            if (preg_match_all(self::TOKEN_PATTERN, $value, $m)) {
                foreach ($m[1] as $name) {
                    $found[$name] = true;
                }
            }
            return $value;
        });
        return array_keys($found);
    }

    /**
     * Apply a callback to every string inside a structure, returning a modified deep copy.
     *
     * @param mixed $data
     * @param callable $callback (string, whether it is stored as HTML) => string
     * @param bool $ishtml whether the data is the content of an HTML field
     * @return mixed
     */
    protected static function walk($data, callable $callback, bool $ishtml = false) {
        if (is_string($data)) {
            return $callback($data, $ishtml);
        }
        if (is_array($data)) {
            $copy = [];
            foreach ($data as $key => $value) {
                $copy[$key] = self::walk($value, $callback);
            }
            return $copy;
        }
        if ($data instanceof \stdClass) {
            $copy = new \stdClass();
            foreach (get_object_vars($data) as $key => $value) {
                $format = $data->{$key . 'format'} ?? null;
                $copy->$key = self::walk($value, $callback, $format !== null && (string)$format === FORMAT_HTML);
            }
            return $copy;
        }
        // Other objects (stored_file and the like) are shared, not copied.
        return $data;
    }

    /**
     * Replace tokens in question data with the values of one row.
     *
     * Values are plain text, so they are escaped where the question stores HTML.
     *
     * @param \stdClass $question
     * @param array $values token => value
     * @return \stdClass deep copy with the values applied
     */
    public static function substitute(\stdClass $question, array $values): \stdClass {
        return self::walk($question, function (string $value, bool $ishtml) use ($values) {
            return preg_replace_callback(self::TOKEN_PATTERN, function ($m) use ($values, $ishtml) {
                if (!array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                return $ishtml ? s($values[$m[1]]) : (string)$values[$m[1]];
            }, $value);
        });
    }

    /**
     * Parse pasted spreadsheet text or CSV into a header and rows.
     *
     * Tab separated input (a paste from a spreadsheet) wins over commas.
     *
     * @param string $text
     * @return array [string[] header, array[] rows]
     */
    public static function parse_table(string $text): array {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return [[], []];
        }
        $lines = explode("\n", $text);
        if (str_contains($lines[0], "\t")) {
            $delimiter = "\t";
        } else {
            $delimiter = str_contains($lines[0], ';') && !str_contains($lines[0], ',') ? ';' : ',';
        }
        $header = array_map(fn($h) => trim(trim($h), '{} '), str_getcsv(array_shift($lines), $delimiter, '"', ''));
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map('trim', str_getcsv($line, $delimiter, '"', ''));
        }
        return [$header, $rows];
    }

    /**
     * Check a parameter table against the tokens of a question.
     *
     * @param string[] $tokens
     * @param string[] $header
     * @param array[] $rows
     * @param int $maxrows
     * @return array list of ['row' => int (0 header), 'col' => int|-1, 'message' => string]
     */
    public static function validate(array $tokens, array $header, array $rows, int $maxrows = self::DEFAULT_MAX_ROWS): array {
        $errors = [];
        if (!$tokens) {
            $errors[] = ['row' => 0, 'col' => -1, 'message' => get_string('variantnotokens', toolkit::COMPONENT)];
            return $errors;
        }
        foreach ($tokens as $token) {
            if (!in_array($token, $header, true)) {
                $errors[] = ['row' => 0, 'col' => -1, 'message' => get_string('variantmissingcolumn', toolkit::COMPONENT, $token)];
            }
        }
        foreach ($header as $col => $name) {
            if (!in_array($name, $tokens, true)) {
                $errors[] = ['row' => 0, 'col' => $col,
                    'message' => get_string('variantunknowncolumn', toolkit::COMPONENT, s($name))];
            }
            if (count(array_keys($header, $name, true)) > 1) {
                $errors[] = ['row' => 0, 'col' => $col,
                    'message' => get_string('variantduplicatecolumn', toolkit::COMPONENT, s($name))];
            }
        }
        if (!$rows) {
            $errors[] = ['row' => 0, 'col' => -1, 'message' => get_string('variantnorows', toolkit::COMPONENT)];
        }
        if (count($rows) > $maxrows) {
            $errors[] = ['row' => 0, 'col' => -1, 'message' => get_string('varianttoomanyrows', toolkit::COMPONENT, $maxrows)];
        }
        $seen = [];
        foreach ($rows as $i => $row) {
            foreach ($header as $col => $name) {
                if (!isset($row[$col]) || trim((string)$row[$col]) === '') {
                    $errors[] = ['row' => $i + 1, 'col' => $col,
                        'message' => get_string('variantemptycell', toolkit::COMPONENT, ['row' => $i + 1, 'col' => s($name)])];
                }
            }
            if (count($row) > count($header)) {
                $errors[] = ['row' => $i + 1, 'col' => -1,
                    'message' => get_string('variantextracells', toolkit::COMPONENT, $i + 1)];
            }
            $key = json_encode(array_slice($row, 0, count($header)));
            if (isset($seen[$key])) {
                $errors[] = ['row' => $i + 1, 'col' => -1,
                    'message' => get_string('variantduplicaterow', toolkit::COMPONENT, ['row' => $i + 1, 'other' => $seen[$key]])];
            } else {
                $seen[$key] = $i + 1;
            }
        }
        return $errors;
    }

    /**
     * Create the variants.
     *
     * @param int $questionid base question version
     * @param string[] $header token names
     * @param array[] $rows values
     * @return int[] new question ids
     * @throws \moodle_exception on validation or import failure
     */
    public static function mint(int $questionid, array $header, array $rows): array {
        global $DB, $COURSE;
        $base = \question_bank::load_question_data($questionid);
        $tokens = self::find_tokens($base);
        $maxrows = (int)(get_config(toolkit::COMPONENT, 'maxvariants') ?: self::DEFAULT_MAX_ROWS);
        if ($errors = self::validate($tokens, $header, $rows, $maxrows)) {
            throw new \moodle_exception('errorvariantinvalid', toolkit::COMPONENT, '', $errors[0]['message']);
        }
        $context = \context::instance_by_id((int)$base->contextid);
        $basecategory = $DB->get_record('question_categories', ['id' => $base->category], '*', MUST_EXIST);
        $category = self::variant_category($basecategory, $base->name);

        // Build one Moodle XML document with every variant.
        $exporter = new \qformat_xml();
        $exporter->setCourse($COURSE);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<quiz>\n";
        foreach ($rows as $i => $row) {
            $values = array_combine($header, array_slice($row, 0, count($header)));
            $variant = self::substitute($base, $values);
            $variant->idnumber = null;
            $variant->name = shorten_text(get_string(
                'variantname',
                toolkit::COMPONENT,
                ['name' => $base->name, 'n' => $i + 1]
            ), 255);
            $xml .= $exporter->writequestion($variant) . "\n";
        }
        $xml .= "</quiz>\n";

        $file = make_request_directory() . '/variants.xml';
        file_put_contents($file, $xml);

        $importer = new \qformat_xml();
        $importer->setCategory($category);
        $importer->setContexts([$context]);
        $importer->setCourse($COURSE);
        $importer->setFilename($file);
        $importer->setRealfilename('variants.xml');
        $importer->setMatchgrades('error');
        $importer->setCatfromfile(false);
        $importer->setContextfromfile(false);
        $importer->setStoponerror(true);
        $importer->set_display_progress(false);

        // The import pipeline prints notifications; keep them out of AJAX and page output.
        ob_start();
        $ok = $importer->importpreprocess() && $importer->importprocess() && $importer->importpostprocess();
        $output = ob_get_clean();
        if (!$ok || count($importer->questionids) !== count($rows)) {
            throw new \moodle_exception('errorvariantimport', toolkit::COMPONENT, '', trim(html_to_text($output, 0, false)));
        }

        // Link variants to their parent entry and mirror the group as a core tag.
        $parententry = (int)$base->questionbankentryid;
        $parentmeta = entry_meta::get($parententry);
        $grouptag = toolkit::VARIANT_TAG_PREFIX . $parententry;
        $newids = array_map('intval', $importer->questionids);
        [$insql, $params] = $DB->get_in_or_equal($newids);
        $entries = $DB->get_records_select_menu(
            'question_versions',
            "questionid $insql",
            $params,
            '',
            'questionid, questionbankentryid'
        );
        foreach ($newids as $newid) {
            entry_meta::update((int)$entries[$newid], [
                'variantparentid' => $parententry,
                'outcomecode' => $parentmeta->outcomecode,
                'bloomlevel' => $parentmeta->bloomlevel,
            ]);
            linter_engine::lint_and_store($newid);
            if (\core_tag_tag::is_enabled('core_question', 'question')) {
                \core_tag_tag::add_item_tag('core_question', 'question', $newid, $context, $grouptag);
            }
        }
        if (\core_tag_tag::is_enabled('core_question', 'question')) {
            \core_tag_tag::add_item_tag('core_question', 'question', $questionid, $context, $grouptag);
        }
        coverage_manager::purge((int)$context->id);

        variants_created::fire([
            'context' => $context,
            'objectid' => $questionid,
            'other' => ['count' => count($newids)],
        ]);
        return $newids;
    }

    /**
     * Find or create the "Variants - name" subcategory below the base category.
     *
     * @param \stdClass $parent base category
     * @param string $basename question name
     * @return \stdClass category record
     */
    protected static function variant_category(\stdClass $parent, string $basename): \stdClass {
        global $DB;
        $name = shorten_text(get_string('variantcategory', toolkit::COMPONENT, $basename), 255);
        $existing = $DB->get_record('question_categories', ['parent' => $parent->id, 'name' => $name,
            'contextid' => $parent->contextid]);
        if ($existing) {
            return $existing;
        }
        $manager = new \core_question\category_manager();
        $id = $manager->add_category(
            $parent->id . ',' . $parent->contextid,
            $name,
            get_string('variantcategoryinfo', toolkit::COMPONENT)
        );
        return $DB->get_record('question_categories', ['id' => $id], '*', MUST_EXIST);
    }
}
