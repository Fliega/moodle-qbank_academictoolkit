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

namespace qbank_academictoolkit\event;

/**
 * Event bank_purpose_updated: question bank purpose changed.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bank_purpose_updated extends toolkit_event_base {
    /**
     * Initialise the event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'qbank_academictoolkit_bank_profile';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventbankpurposeupdated', 'qbank_academictoolkit');
    }

    /**
     * Human readable description, built from ids only.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' changed the purpose of the question bank with context id " .
            "'{$this->contextid}' to '" . s($this->other['purpose']) . "'.";
    }

    /**
     * Page where the action can be seen.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return self::bank_url($this->contextinstanceid);
    }

    /**
     * Validate the custom data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['purpose'])) {
            throw new \coding_exception('The \'purpose\' value must be set in other.');
        }
    }

    /**
     * Restore mapping of the object id.
     *
     * @return array|string
     */
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Restore mapping of the other data.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
