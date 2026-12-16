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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Assign a policy preset to a course category.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_assign_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('autocomplete', 'categoryid', get_string('category'), \core_course_category::make_categories_list());
        $mform->addRule('categoryid', null, 'required', null, 'client');
        $policies = [0 => get_string('policynone', toolkit::COMPONENT)] + $this->_customdata['policies'];
        $mform->addElement('select', 'policyid', get_string('policy', toolkit::COMPONENT), $policies);
        $mform->addElement('advcheckbox', 'locked', get_string('policylocked', toolkit::COMPONENT));
        $mform->addHelpButton('locked', 'policylocked', toolkit::COMPONENT);
        $mform->addElement('hidden', 'action', 'assign');
        $mform->setType('action', PARAM_ALPHA);
        $this->add_action_buttons(false, get_string('policyassign', toolkit::COMPONENT));
    }
}
