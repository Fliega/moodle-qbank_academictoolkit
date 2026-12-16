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
 * Site administration settings of the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use qbank_academictoolkit\manager\profile_manager;

if ($hassiteconfig) {
    $component = 'qbank_academictoolkit';
    $categoryname = 'qbank_academictoolkit_category';
    $ADMIN->add('qbanksettings', new admin_category(
        $categoryname,
        new lang_string('pluginname', $component),
        $plugininfo->is_enabled() === false
    ));

    // Settings page; the core loader adds $settings under qbanksettings, we place it in our category instead.
    $page = new admin_settingpage(
        'qbank_academictoolkit',
        new lang_string('settingsdefaults', $component),
        'moodle/site:config',
        $plugininfo->is_enabled() === false
    );

    if ($ADMIN->fulltree) {
        $purposes = [];
        foreach (profile_manager::PURPOSES as $purpose) {
            $purposes[$purpose] = new lang_string('purpose_' . $purpose, $component);
        }
        $page->add(new admin_setting_heading(
            "$component/profileheading",
            new lang_string('settingsprofiles', $component),
            new lang_string('settingsprofiles_desc', $component)
        ));
        $page->add(new admin_setting_configselect(
            "$component/defaultpurpose",
            new lang_string('setting_defaultpurpose', $component),
            new lang_string('setting_defaultpurpose_help', $component),
            profile_manager::PURPOSE_GENERAL,
            $purposes
        ));

        $page->add(new admin_setting_heading(
            "$component/thresholdheading",
            new lang_string('thresholds', $component),
            new lang_string('settingsthresholds_desc', $component)
        ));
        $floats = [
            'min_discrimination' => 0.15,
            'critical_discrimination' => 0.05,
            'facility_low' => 20,
            'facility_high' => 95,
        ];
        foreach ($floats as $key => $default) {
            $page->add(new admin_setting_configtext(
                "$component/$key",
                new lang_string('setting_' . $key, $component),
                new lang_string('setting_' . $key . '_help', $component),
                $default,
                PARAM_FLOAT,
                6
            ));
        }
        $ints = ['cooldown_days' => 180, 'max_exposure' => 6, 'lo_target' => 3];
        foreach ($ints as $key => $default) {
            $page->add(new admin_setting_configtext(
                "$component/$key",
                new lang_string('setting_' . $key, $component),
                new lang_string('setting_' . $key . '_help', $component),
                $default,
                PARAM_INT,
                6
            ));
        }
        $page->add(new admin_setting_configcheckbox(
            "$component/block_ready_on_lint_error",
            new lang_string('setting_block_ready_on_lint_error', $component),
            new lang_string('setting_block_ready_on_lint_error_help', $component),
            0
        ));

        $page->add(new admin_setting_heading("$component/linterheading", new lang_string('settingslinter', $component), ''));
        $page->add(new admin_setting_configtext(
            "$component/lengthcluing",
            new lang_string('setting_lengthcluing', $component),
            new lang_string('setting_lengthcluing_help', $component),
            45,
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtextarea(
            "$component/qualifiers",
            new lang_string('setting_qualifiers', $component),
            new lang_string('setting_qualifiers_help', $component),
            'always,never,all of the above,none of the above',
            PARAM_TEXT,
            60,
            3
        ));
        $page->add(new admin_setting_configtext(
            "$component/duplicatethreshold",
            new lang_string('setting_duplicatethreshold', $component),
            new lang_string('setting_duplicatethreshold_help', $component),
            85,
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            "$component/maxvariants",
            new lang_string('setting_maxvariants', $component),
            new lang_string('setting_maxvariants_help', $component),
            100,
            PARAM_INT,
            4
        ));

        // Any change of a default can alter resolved profiles everywhere.
        foreach ($page->settings as $setting) {
            $setting->set_updatedcallback([profile_manager::class, 'purge_all']);
        }
    }
    $ADMIN->add($categoryname, $page);
    $ADMIN->add($categoryname, new admin_externalpage(
        'qbank_academictoolkit_policies',
        new lang_string('policies', $component),
        new moodle_url('/question/bank/academictoolkit/policies.php'),
        'moodle/site:config',
        $plugininfo->is_enabled() === false
    ));

    // Tell the core loader not to add its own page.
    $settings = null;
}
