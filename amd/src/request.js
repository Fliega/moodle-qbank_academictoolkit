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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Notification from 'core/notification';
import {getString} from 'core/str';

/** @type {number} Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/** @type {Promise<string>} Loaded with the page: without a connection it could not be fetched any more. */
const unreachable = getString('errorunreachable', 'qbank_academictoolkit');
const signedOut = getString('errorsignedout', 'qbank_academictoolkit');
const closeLabel = getString('closebuttontitle', 'core');

/** @type {string[]} Codes of Moodle for a session that has ended or been replaced. */
const SESSION = ['servicerequireslogin', 'invalidsesskey'];

/**
 * An error of a request that got no usable answer.
 *
 * @param {Promise<string>} message Text for people.
 * @returns {Promise<Error>}
 */
const lost = async(message) => Object.assign(new Error(await message), {lost: true});

/**
 * Says why a request has failed.
 *
 * The error dialogue of Moodle loads its parts from the server, so without a connection nothing would appear. Lost requests
 * get a message that is made here.
 *
 * @param {Error} error
 */
export const tell = async(error) => {
    if (!error?.lost) {
        Notification.exception(error);
        return;
    }
    const label = await closeLabel;
    document.querySelector('.qbat-notice')?.remove();
    const notice = document.createElement('div');
    notice.className = 'qbat-notice alert alert-danger alert-dismissible shadow';
    notice.setAttribute('role', 'alert');
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn-close';
    button.setAttribute('aria-label', label);
    button.addEventListener('click', () => notice.remove());
    notice.append(error.message, button);
    document.body.append(notice);
};

/**
 * Fetches an address, but not for ever.
 *
 * @param {string} url Address.
 * @param {object} options Options of fetch.
 * @param {Function} read Reads the body, which counts towards the limit as well.
 * @returns {Promise<*>}
 */
const load = async(url, options, read) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), TIMEOUT);
    try {
        const response = await fetch(url, {...options, signal: abort.signal});
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        return await read(response);
    } catch (error) {
        // No connection, no reply in time, or a reply of a server in trouble. The texts of the browser help nobody.
        throw await lost(unreachable);
    } finally {
        clearTimeout(timer);
    }
};

/**
 * Takes over the key of a new session after a login in another tab.
 *
 * It counts only when the same person has logged in: at a shared computer, nothing may be sent in the name of the next one.
 *
 * @param {string} used Key of the request that has failed.
 * @returns {Promise<boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request has failed at the same time and was quicker.
        return true;
    }
    const page = await load(window.location.href, {}, (response) => response.text());
    const key = page.match(/"sesskey":"(\w+)"/)?.[1];
    const user = page.match(/"userId":(\d+)/)?.[1];
    if (!key || key === used || Number(user) !== Number(Config.userId)) {
        return false;
    }
    Config.sesskey = key;
    // The forms of the page are sent with the key as well.
    document.querySelectorAll('input[name="sesskey"]').forEach((input) => {
        input.value = key;
    });
    return true;
};

/**
 * Sends one call.
 *
 * @param {string} methodname Name of the function.
 * @param {object} args Arguments.
 * @returns {Promise<object>} Result.
 */
const send = async(methodname, args) => {
    const reply = await load(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, (response) => response.json());
    const result = Array.isArray(reply) ? reply[0] : reply;
    if (result?.error) {
        throw result.exception || Object.assign(new Error(result.error), {errorcode: result.errorcode});
    }
    if (!result || !('data' in result)) {
        throw await lost(unreachable);
    }
    return result.data;
};

/**
 * Calls a web service.
 *
 * @param {string} methodname Name of the function.
 * @param {object} args Arguments.
 * @returns {Promise<object>} Result.
 */
export const request = async(methodname, args) => {
    const used = Config.sesskey;
    try {
        const result = await send(methodname, args);
        document.querySelector('.qbat-notice')?.remove();
        return result;
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        if (!await renewKey(used)) {
            throw await lost(signedOut);
        }
        const result = await send(methodname, args);
        document.querySelector('.qbat-notice')?.remove();
        return result;
    }
};
