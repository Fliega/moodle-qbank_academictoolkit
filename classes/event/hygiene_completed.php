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
 * Event hygiene_completed: semester hygiene completed.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hygiene_completed extends toolkit_event_base {
    /**
     * Initialise the event data.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventhygienecompleted', 'qbank_academictoolkit');
    }

    /**
     * Human readable description, built from ids only.
     *
     * @return string
     */
    public function get_description() {
        return self::actor_text($this->userid, $this->other) . " stamped exposure on " .
            "'{$this->other['exposed']}' question bank entries and flagged '{$this->other['flagged']}' entries " .
            "for review.";
    }

    /**
     * Page where the action can be seen.
     *
     * @return \moodle_url|null
     */
    public function get_url() {
        return null;
    }

    /**
     * Validate the custom data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['exposed'])) {
            throw new \coding_exception('The \'exposed\' value must be set in other.');
        }
        if (!isset($this->other['flagged'])) {
            throw new \coding_exception('The \'flagged\' value must be set in other.');
        }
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
