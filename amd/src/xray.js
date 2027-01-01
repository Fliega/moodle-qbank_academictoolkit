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
 * Inline X-Ray drawer below question rows and the quiz usage dialog.
 *
 * @module     qbank_academictoolkit/xray
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getUsage, getXray} from './repository';
import {tell} from './request';
import Templates from 'core/templates';
import Pending from 'core/pending';
import Modal from 'core/modal';
import {getString} from 'core/str';

const SELECTORS = {
    toggle: '[data-action="qbat-xray-toggle"]',
    usage: '[data-action="qbat-show-usage"]',
};

let expanding = 0;
let usageopen = false;

/**
 * Render a template into a native promise.
 *
 * @param {String} name
 * @param {Object} context
 * @returns {Promise<String>}
 */
const render = (name, context) => Promise.resolve(Templates.render('qbank_academictoolkit/' + name, context));

/**
 * Open or close the drawer of one row.
 *
 * @param {HTMLElement} toggle
 * @param {Boolean|null} force true to open, false to close, null to switch
 * @returns {Promise<Boolean>} false when the content could not be loaded
 */
const toggleRow = async(toggle, force = null) => {
    const row = toggle.closest('tr');
    const id = toggle.dataset.questionid;
    const open = toggle.getAttribute('aria-expanded') === 'true';
    const target = force === null ? !open : force;
    if (target === open) {
        return true;
    }
    let drawer = document.getElementById(`qbat-xray-${id}`);
    toggle.setAttribute('aria-expanded', target ? 'true' : 'false');
    toggle.classList.toggle('qbat-open', target);
    if (!target) {
        drawer?.classList.add('d-none');
        return true;
    }
    if (drawer) {
        drawer.classList.remove('d-none');
        return true;
    }
    const pending = new Pending('qbank_academictoolkit/xray:open');
    drawer = document.createElement('tr');
    drawer.id = `qbat-xray-${id}`;
    drawer.className = 'qbat-xray-row';
    const cell = document.createElement('td');
    cell.colSpan = row.children.length;
    drawer.appendChild(cell);
    // Before the first pause, so that a quick second click finds the row.
    row.after(drawer);
    try {
        cell.textContent = await getString('loading', 'core');
        const data = await getXray(parseInt(id, 10));
        cell.innerHTML = await render('xray_drawer', data);
        return true;
    } catch (error) {
        drawer.remove();
        toggle.setAttribute('aria-expanded', 'false');
        toggle.classList.remove('qbat-open');
        tell(error);
        return false;
    } finally {
        pending.resolve();
    }
};

/**
 * Show the quizzes that use a question.
 *
 * @param {HTMLElement} badge
 */
const showUsage = async(badge) => {
    if (usageopen) {
        return;
    }
    usageopen = true;
    const pending = new Pending('qbank_academictoolkit/xray:usage');
    try {
        const data = await getUsage(parseInt(badge.dataset.questionid, 10));
        await Modal.create({
            title: getString('usagelist', 'qbank_academictoolkit'),
            body: render('usage_popover', data),
            large: true,
            show: true,
            removeOnClose: true,
        });
    } catch (error) {
        tell(error);
    } finally {
        usageopen = false;
        pending.resolve();
    }
};

/**
 * Initialise once per page.
 */
export const init = () => {
    if (document.body.dataset.qbatXray) {
        return;
    }
    document.body.dataset.qbatXray = '1';

    document.addEventListener('click', (e) => {
        const toggle = e.target.closest(SELECTORS.toggle);
        if (toggle) {
            e.preventDefault();
            toggleRow(toggle);
            return;
        }
        const badge = e.target.closest(SELECTORS.usage);
        if (badge) {
            e.preventDefault();
            showUsage(badge);
        }
    });

    document.addEventListener('qbat:expandall', (e) => {
        // Open in sequence; a page of 100 questions must not fire 100 parallel requests.
        // The first failure ends it, else an outage shows a message for each question.
        const run = ++expanding;
        const toggles = [...document.querySelectorAll(SELECTORS.toggle)];
        toggles.reduce((chain, toggle) => chain.then((ok) => ok && run === expanding && toggleRow(toggle, e.detail.expand)),
            Promise.resolve(true));
    });
};
