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
 * Smart import upload: file, format and target category.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement(
            'filepicker',
            'importfile',
            get_string('importfile', toolkit::COMPONENT),
            null,
            ['accepted_types' => ['.txt', '.gift', '.xml'], 'maxbytes' => 0]
        );
        $mform->addRule('importfile', null, 'required', null, 'client');
        $mform->addHelpButton('importfile', 'importfile', toolkit::COMPONENT);

        $mform->addElement('select', 'format', get_string('importformat', toolkit::COMPONENT), [
            'gift' => get_string('pluginname', 'qformat_gift'),
            'xml' => get_string('pluginname', 'qformat_xml'),
        ]);

        $mform->addElement('select', 'categoryid', get_string('category', 'question'), $this->_customdata['categories']);

        $mform->addElement('hidden', 'cmid');
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'view', 'import');
        $mform->setType('view', PARAM_ALPHA);
        $this->add_action_buttons(false, get_string('importpreview', toolkit::COMPONENT));
    }
}
