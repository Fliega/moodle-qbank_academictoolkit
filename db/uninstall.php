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
 * Uninstall cleanup. Core drops the tables in install.xml, config, capabilities,
 * tasks, caches, message providers and events; this removes what remains.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove leftovers: tables renamed by the schema check, user preferences and tags would stay otherwise.
 *
 * Mirrored core tags stay on purpose: they belong to the questions and keep working without the plugin.
 *
 * @return bool
 */
function xmldb_qbank_academictoolkit_uninstall() {
    global $DB;
    $dbman = $DB->get_manager();
    foreach (\qbank_academictoolkit\local\schema_check::TABLES as $table) {
        $names = array_merge(
            [\qbank_academictoolkit\local\schema_check::old_name($table)],
            \qbank_academictoolkit\local\schema_check::legacy_names($table)
        );
        foreach ($names as $name) {
            $old = new xmldb_table($name);
            if ($dbman->table_exists($old)) {
                $dbman->drop_table($old);
            }
        }
    }
    $DB->delete_records('user_preferences', ['name' => 'qbank_academictoolkit_expandall']);
    return true;
}
