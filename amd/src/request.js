// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Requests of the toolkit.
 *
 * The module core/ajax opens the login page when the session has ended, and a blueprint or a review comment that is not saved
 * yet would be lost then. Here the request fails, and the page stays as it is.
 *
 * @module     qbank_academictoolkit/request
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getString} from 'core/str';

/** @type {number} Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/** @type {Promise<string>} Loaded with the page: without a connection it could not be fetched any more. */
const unreachable = getString('errorunreachable', 'qbank_academictoolkit');

/**
 * Calls a web service.
 *
 * @param {string} methodname Name of the function.
 * @param {object} args Arguments.
 * @returns {Promise<object>} Result.
 */
export const request = async(methodname, args) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), TIMEOUT);
    let result;
    try {
        const response = await fetch(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: abort.signal,
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        const reply = await response.json();
        result = Array.isArray(reply) ? reply[0] : reply;
    } catch (error) {
        // No connection, no reply in time, or a reply of a server in trouble. The texts of the browser help nobody.
        throw new Error(await unreachable);
    } finally {
        clearTimeout(timer);
    }
    if (result.error) {
        throw result.exception || new Error(result.error);
    }
    return result.data;
};
