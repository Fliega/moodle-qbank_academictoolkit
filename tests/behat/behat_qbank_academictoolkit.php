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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Steps of the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qbank_academictoolkit extends behat_base {
    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside the academic toolkit
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Stops the page change after the next sending of the form, as the Escape key does.
     *
     * @Given sending the blueprint is stopped beside the academic toolkit
     */
    public function sending_is_stopped(): void {
        $this->execute_script("const stop = (e) => {
                if (!e.defaultPrevented) {
                    e.preventDefault();
                    window.removeEventListener('submit', stop);
                }
            };
            window.addEventListener('submit', stop);");
    }

    /**
     * Lets every further request of the page fail.
     *
     * @Given the connection is lost beside the academic toolkit
     */
    public function the_connection_is_lost(): void {
        $this->execute_script("window.fetch = () => Promise.reject(new TypeError('Failed to fetch'));");
    }
}
