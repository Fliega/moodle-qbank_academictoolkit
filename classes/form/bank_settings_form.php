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
 * Bank settings: purpose, thresholds and the learning outcome list.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bank_settings_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $locked = !empty($this->_customdata['locked']);
        $policyname = $this->_customdata['policyname'] ?? null;

        if ($locked) {
            $mform->addElement('static', 'lockednotice', '', \html_writer::div(
                get_string($policyname ? 'lockedbypolicy' : 'lockedbyadmin', toolkit::COMPONENT, s($policyname)),
                'alert alert-info mb-0'
            ));
        }

        $mform->addElement('header', 'purposehdr', get_string('purpose', toolkit::COMPONENT));
        $purposes = [];
        foreach (profile_manager::PURPOSES as $purpose) {
            $purposes[$purpose] = get_string('purpose_' . $purpose, toolkit::COMPONENT);
        }
        $mform->addElement('select', 'purpose', get_string('purpose', toolkit::COMPONENT), $purposes);
        $mform->addHelpButton('purpose', 'purpose', toolkit::COMPONENT);

        $mform->addElement('header', 'thresholdshdr', get_string('thresholds', toolkit::COMPONENT));
        foreach (profile_manager::THRESHOLDS as $key => $type) {
            if ($type === PARAM_BOOL) {
                $mform->addElement('advcheckbox', $key, get_string('setting_' . $key, toolkit::COMPONENT));
            } else {
                $mform->addElement('text', $key, get_string('setting_' . $key, toolkit::COMPONENT), ['size' => 8]);
                $mform->setType($key, $type);
            }
            $mform->addHelpButton($key, 'setting_' . $key, toolkit::COMPONENT);
            if ($locked) {
                $mform->freeze($key);
            }
        }
        if ($locked) {
            $mform->freeze('purpose');
        }

        $mform->addElement('header', 'outcomeshdr', get_string('outcomes', toolkit::COMPONENT));
        $mform->addElement(
            'textarea',
            'outcomes',
            get_string('outcomelist', toolkit::COMPONENT),
            ['rows' => 8, 'cols' => 60, 'class' => 'font-monospace']
        );
        // Cleaned line by line in profile_manager::save_bank_settings(): a "<" would cut all lines after it here.
        $mform->setType('outcomes', PARAM_RAW);
        $mform->addHelpButton('outcomes', 'outcomelist', toolkit::COMPONENT);
        $mform->setExpanded('outcomeshdr');

        if (!empty($this->_customdata['canlock'])) {
            $mform->addElement('header', 'adminhdr', get_string('adminlock', toolkit::COMPONENT));
            $mform->addElement('advcheckbox', 'lockedbyadmin', get_string('adminlock', toolkit::COMPONENT));
            $mform->addHelpButton('lockedbyadmin', 'adminlock', toolkit::COMPONENT);
        }

        $mform->addElement('hidden', 'cmid');
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'view', 'settings');
        $mform->setType('view', PARAM_ALPHA);
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = profile_manager::threshold_errors($data) + parent::validation($data, $files);
        [, $outcomeerrors] = self::parse_outcomes((string)($data['outcomes'] ?? ''));
        if ($outcomeerrors) {
            $errors['outcomes'] = implode(' ', $outcomeerrors);
        }
        return $errors;
    }

    /**
     * Parse "CODE | description" lines.
     *
     * @param string $text
     * @return array [code => description, list of error messages]
     */
    public static function parse_outcomes(string $text): array {
        $outcomes = [];
        $errors = [];
        foreach (preg_split('/\R/', $text) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$code, $description] = array_pad(explode('|', $line, 2), 2, '');
            $clean = toolkit::clean_outcome_code($code);
            if ($clean === '') {
                $errors[] = get_string('erroroutcomeline', toolkit::COMPONENT, $n + 1);
                continue;
            }
            if (isset($outcomes[$clean])) {
                $errors[] = get_string('erroroutcomeduplicate', toolkit::COMPONENT, $clean);
                continue;
            }
            $outcomes[$clean] = trim($description);
        }
        return [$outcomes, $errors];
    }

    /**
     * Turn an outcome list back into text.
     *
     * @param array $outcomes
     * @return string
     */
    public static function format_outcomes(array $outcomes): string {
        $lines = [];
        foreach ($outcomes as $code => $description) {
            $lines[] = $description === '' ? $code : $code . ' | ' . $description;
        }
        return implode("\n", $lines);
    }
}
