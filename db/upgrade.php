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
 * Upgrade steps.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_qbank_academictoolkit_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121400) {
        // A site may carry an earlier or different build of this component. Tables whose columns
        // differ from install.xml are kept under another name and created again; missing ones are created.
        // Tables of builds that used the short qbank_acad_ prefix are moved to the current names first.
        \qbank_academictoolkit\local\schema_check::rename_legacy($dbman);
        \qbank_academictoolkit\local\schema_check::reconcile($dbman);
        upgrade_plugin_savepoint(true, 2026121400, 'qbank', 'academictoolkit');
    }

    if ($oldversion < 2026121501) {
        // Table names now start with the full component name (qbank_academictoolkit_), as the plugin
        // validation requires. Rename the qbank_acad_ tables of earlier builds, keeping their data.
        \qbank_academictoolkit\local\schema_check::rename_legacy($dbman);
        \qbank_academictoolkit\local\schema_check::reconcile($dbman);
        upgrade_plugin_savepoint(true, 2026121501, 'qbank', 'academictoolkit');
    }

    if ($oldversion < 2026122700) {
        // Text hashes of questions with a "<" were made from the text before it, so exact duplicates were missed.
        \qbank_academictoolkit\task\lint_bank_task::queue(0);
        upgrade_plugin_savepoint(true, 2026122700, 'qbank', 'academictoolkit');
    }

    if ($oldversion < 2026122701) {
        // What learners typed was stored with the figures of the answers, and got into backups without user data.
        \qbank_academictoolkit\manager\psychometric_sync::forget_typed_responses();
        upgrade_plugin_savepoint(true, 2026122701, 'qbank', 'academictoolkit');
    }

    return true;
}
