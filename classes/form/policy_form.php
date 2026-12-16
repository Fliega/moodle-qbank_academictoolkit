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

namespace qbank_academictoolkit\form;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\profile_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Create or edit an institutional policy preset.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('text', 'name', get_string('policyname', toolkit::COMPONENT), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');

        $purposes = ['' => get_string('policynopurpose', toolkit::COMPONENT)];
        foreach (profile_manager::PURPOSES as $purpose) {
            $purposes[$purpose] = get_string('purpose_' . $purpose, toolkit::COMPONENT);
        }
        $mform->addElement('select', 'purpose', get_string('policypurpose', toolkit::COMPONENT), $purposes);
        $mform->addHelpButton('purpose', 'policypurpose', toolkit::COMPONENT);

        foreach (profile_manager::THRESHOLDS as $key => $type) {
            if ($type === PARAM_BOOL) {
                $mform->addElement('advcheckbox', $key, get_string('setting_' . $key, toolkit::COMPONENT));
            } else {
                $mform->addElement('text', $key, get_string('setting_' . $key, toolkit::COMPONENT), ['size' => 8]);
                $mform->setType($key, $type);
            }
            $mform->addHelpButton($key, 'setting_' . $key, toolkit::COMPONENT);
        }
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            $errors['name'] = get_string('errorpolicyname', toolkit::COMPONENT);
        } else if (
            $DB->record_exists_select(
                'qbank_academictoolkit_policy',
                $DB->sql_equal('name', ':name', false) . ' AND id <> :id',
                ['name' => $name, 'id' => (int)($data['id'] ?? 0)]
            )
        ) {
            $errors['name'] = get_string('errorpolicyduplicate', toolkit::COMPONENT, s($name));
        }
        if (isset($data['facility_low'], $data['facility_high']) && $data['facility_low'] >= $data['facility_high']) {
            $errors['facility_high'] = get_string('errorfacilityorder', toolkit::COMPONENT);
        }
        return $errors;
    }
}
