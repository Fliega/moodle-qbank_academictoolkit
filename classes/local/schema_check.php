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

namespace qbank_academictoolkit\local;

/**
 * Brings tables of an older or foreign build of this component in line with install.xml.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_check {
    /** @var string[] Tables defined in install.xml. */
    public const TABLES = [
        'qbank_academictoolkit_bank_profile',
        'qbank_academictoolkit_entry_meta',
        'qbank_academictoolkit_psychometrics',
        'qbank_academictoolkit_blueprints',
        'qbank_academictoolkit_review',
        'qbank_academictoolkit_policy',
        'qbank_academictoolkit_policy_cat',
    ];

    /** @var string Table name prefix: the full component name, as moodle-plugin-ci requires. */
    public const PREFIX = 'qbank_academictoolkit_';

    /** @var string Prefix of the tables in builds before 2026121501. */
    public const LEGACY_PREFIX = 'qbank_acad_';

    /** @var string Prefix of tables set aside by builds before 2026121501. */
    public const LEGACY_OLD_PREFIX = 'qbatold_';

    /**
     * Name under which a mismatching table is kept.
     *
     * Table names may have 53 characters from Moodle 4.3 (63 minus the 10 character site prefix);
     * the longest name here has 39.
     *
     * @param string $table
     * @return string
     */
    public static function old_name(string $table): string {
        return self::PREFIX . 'old_' . substr($table, strlen(self::PREFIX));
    }

    /**
     * Legacy names a table may still have on sites that ran an earlier build.
     *
     * @param string $table current name
     * @return string[] [legacy name, legacy set-aside name]
     */
    public static function legacy_names(string $table): array {
        $suffix = substr($table, strlen(self::PREFIX));
        return [self::LEGACY_PREFIX . $suffix, substr(self::LEGACY_OLD_PREFIX . $suffix, 0, 28)];
    }

    /**
     * Move tables of earlier builds (qbank_acad_*) to the current names, keeping their data.
     *
     * Safe to run more than once. When the current table already exists and is empty (created by
     * a fresh install step), it gives way to the legacy table; when it already holds data the
     * legacy table is left alone and dropped on uninstall.
     *
     * @param \database_manager $dbman
     * @return string[] tables that were renamed
     */
    public static function rename_legacy(\database_manager $dbman): array {
        global $DB;
        $renamed = [];
        foreach (self::TABLES as $name) {
            [$legacy] = self::legacy_names($name);
            $legacytable = new \xmldb_table($legacy);
            if (!$dbman->table_exists($legacytable)) {
                continue;
            }
            $current = new \xmldb_table($name);
            if ($dbman->table_exists($current)) {
                if ($DB->count_records($name) > 0) {
                    continue;
                }
                $dbman->drop_table($current);
            }
            $dbman->rename_table($legacytable, $name);
            $renamed[] = $name;
        }
        return $renamed;
    }

    /**
     * Compare and fix every table.
     *
     * @param \database_manager $dbman
     * @return string[] tables that were renamed
     */
    public static function reconcile(\database_manager $dbman): array {
        global $CFG, $DB;
        $file = $CFG->dirroot . '/question/bank/academictoolkit/db/install.xml';
        $xmldb = new \xmldb_file($file);
        $xmldb->loadXMLStructure();
        $structure = $xmldb->getStructure();
        $renamed = [];
        foreach (self::TABLES as $name) {
            $table = new \xmldb_table($name);
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $name);
                continue;
            }
            $expected = array_map(fn($f) => $f->getName(), $structure->getTable($name)->getFields());
            $actual = array_keys($DB->get_columns($name, false));
            sort($expected);
            sort($actual);
            if ($expected === $actual) {
                continue;
            }
            $old = new \xmldb_table(self::old_name($name));
            if ($dbman->table_exists($old)) {
                $dbman->drop_table($old);
            }
            $dbman->rename_table($table, self::old_name($name));
            $dbman->install_one_table_from_xmldb_file($file, $name);
            $renamed[] = $name;
        }
        return $renamed;
    }
}
