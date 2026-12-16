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
 * Event variants_created: question variants created.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class variants_created extends toolkit_event_base {
    /**
     * Initialise the event data.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'question';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventvariantscreated', 'qbank_academictoolkit');
    }

    /**
     * Human readable description, built from ids only.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' created '{$this->other['count']}' variants of the question " .
            "with id '{$this->objectid}'.";
    }

    /**
     * Page where the action can be seen.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return new \moodle_url(
            '/question/bank/academictoolkit/variants.php',
            ['cmid' => $this->contextinstanceid, 'id' => $this->objectid]
        );
    }

    /**
     * Validate the custom data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['count'])) {
            throw new \coding_exception('The \'count\' value must be set in other.');
        }
    }

    /**
     * Restore mapping of the object id.
     *
     * @return array|string
     */
    public static function get_objectid_mapping() {
        return ['db' => 'question', 'restore' => 'question'];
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
