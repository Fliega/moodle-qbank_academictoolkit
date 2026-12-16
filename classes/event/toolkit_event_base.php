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
 * Shared base for all Academic Toolkit events.
 *
 * Provides the URL helper for bank pages and the wording for automatic actions,
 * so cron-driven events never read as if a person had done them.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class toolkit_event_base extends \core\event\base {
    /**
     * URL of a toolkit page for a question bank module.
     *
     * @param int $cmid course module id of the bank
     * @param string $view toolkit tab
     * @return \moodle_url
     */
    protected static function bank_url(int $cmid, string $view = 'overview'): \moodle_url {
        return new \moodle_url('/question/bank/academictoolkit/toolkit.php', ['cmid' => $cmid, 'view' => $view]);
    }

    /**
     * Subject of a description: a user or the automatic task runner.
     *
     * @param int|null $userid
     * @param array|null $other
     * @return string
     */
    protected static function actor_text(?int $userid, ?array $other): string {
        if (!empty($other['automatic']) || empty($userid)) {
            return 'An automatic task';
        }
        return "The user with id '{$userid}'";
    }

    /**
     * Create and trigger an event in one go.
     *
     * Call only after the change it describes is committed.
     *
     * @param array $data event data as for create()
     * @return static
     */
    public static function fire(array $data): self {
        $event = static::create($data);
        $event->trigger();
        return $event;
    }
}
