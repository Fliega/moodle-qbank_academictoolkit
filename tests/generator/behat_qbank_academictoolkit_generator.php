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
 * Behat data generator of the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qbank_academictoolkit_generator extends behat_generator_base {
    /**
     * Entities Behat can create.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'policies' => [
                'singular' => 'policy',
                'datagenerator' => 'policy',
                'required' => ['name'],
                'switchids' => ['category' => 'categoryid'],
            ],
        ];
    }
}
