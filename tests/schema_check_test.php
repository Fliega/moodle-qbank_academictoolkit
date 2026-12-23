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

use qbank_academictoolkit\local\schema_check;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/ddllib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\local\schema_check::class)]
/**
 * Installed schema matches install.xml, and the upgrade reconcile step repairs a foreign schema.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\local\schema_check
 */
final class schema_check_test extends \advanced_testcase {
    public function test_installed_columns_match_install_xml(): void {
        global $CFG, $DB;
        $xmldb = new \xmldb_file($CFG->dirroot . '/question/bank/academictoolkit/db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        $tables = $xmldb->getStructure()->getTables();
        $this->assertCount(count(schema_check::TABLES), $tables);
        foreach ($tables as $table) {
            // Plugin validation wants the full component as prefix; core allows 53 characters.
            $this->assertStringStartsWith('qbank_academictoolkit_', $table->getName());
            $this->assertLessThanOrEqual(\xmldb_table::NAME_MAX_LENGTH, strlen($table->getName()));
            $this->assertLessThanOrEqual(
                \xmldb_table::NAME_MAX_LENGTH,
                strlen(schema_check::old_name($table->getName()))
            );
            $expected = array_map(fn($f) => $f->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($table->getName(), false));
            sort($expected);
            sort($actual);
            $this->assertSame($expected, $actual, $table->getName());
        }
    }

    public function test_reconcile_renames_foreign_table(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $DB->insert_record('qbank_academictoolkit_policy', (object)['name' => 'Alt', 'configjson' => '{}', 'usermodified' => 0,
            'timecreated' => 1, 'timemodified' => 1]);
        // Simulate an earlier build with a different column.
        $dbman->add_field(
            new \xmldb_table('qbank_academictoolkit_policy'),
            new \xmldb_field('legacyflag', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0')
        );

        $renamed = schema_check::reconcile($dbman);

        $this->assertSame(['qbank_academictoolkit_policy'], $renamed);
        $old = schema_check::old_name('qbank_academictoolkit_policy');
        $this->assertTrue($dbman->table_exists($old));
        $this->assertSame(1, $DB->count_records($old));
        $this->assertSame(0, $DB->count_records('qbank_academictoolkit_policy'));
        $this->assertArrayNotHasKey('legacyflag', $DB->get_columns('qbank_academictoolkit_policy', false));
        $this->assertSame([], schema_check::reconcile($dbman));
        $dbman->drop_table(new \xmldb_table($old));
    }

    public function test_rename_legacy_keeps_data(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $DB->insert_record('qbank_academictoolkit_policy', (object)['name' => 'Fakultät', 'configjson' => '{}',
            'usermodified' => 0, 'timecreated' => 1, 'timemodified' => 1]);
        // Simulate a site of an earlier build: data in qbank_acad_policy, an empty table under the new name.
        [$legacy] = schema_check::legacy_names('qbank_academictoolkit_policy');
        $this->assertSame('qbank_acad_policy', $legacy);
        $dbman->rename_table(new \xmldb_table('qbank_academictoolkit_policy'), $legacy);
        $dbman->install_one_table_from_xmldb_file(
            $CFG->dirroot . '/question/bank/academictoolkit/db/install.xml',
            'qbank_academictoolkit_policy'
        );

        $this->assertSame(['qbank_academictoolkit_policy'], schema_check::rename_legacy($dbman));
        $this->assertFalse($dbman->table_exists($legacy));
        $this->assertSame('Fakultät', $DB->get_field('qbank_academictoolkit_policy', 'name', []));
        $this->assertSame([], schema_check::rename_legacy($dbman));
    }
}
