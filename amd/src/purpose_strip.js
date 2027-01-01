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
 * Bank purpose switcher: changes the purpose without a reload and shows or hides
 * the columns, badges and actions of the features it enables.
 *
 * @module     qbank_academictoolkit/purpose_strip
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setBankPurpose} from './repository';
import {tell} from './request';
import {getString} from 'core/str';
import {add as addToast} from 'core/toast';
import Pending from 'core/pending';
import {setUserPreference} from 'core_user/repository';

const SELECTORS = {
    strip: '[data-region="qbat-strip"]',
    purpose: '[data-action="qbat-set-purpose"]',
    expandAll: '[data-action="qbat-expand-all"]',
};

/** @type {Promise} The changes one after the other: the last click has to be the last one on the server. */
let queue = Promise.resolve();
let clicks = 0;
let saved = null;

/**
 * Show the elements of active features and hide the others.
 *
 * @param {String[]} all every feature key
 * @param {String[]} active active feature keys
 */
export const applyFeatures = (all, active) => {
    all.forEach((feature) => {
        document.querySelectorAll(`.qbat-feature-${feature}`).forEach((el) => {
            el.classList.toggle('d-none', !active.includes(feature));
        });
    });
};

/**
 * Mark the chosen purpose button.
 *
 * @param {HTMLElement} strip
 * @param {String} purpose
 */
const markPurpose = (strip, purpose) => {
    strip.querySelectorAll(SELECTORS.purpose).forEach((button) => {
        const active = button.dataset.purpose === purpose;
        button.classList.toggle('btn-primary', active);
        button.classList.toggle('btn-outline-secondary', !active);
        button.setAttribute('aria-checked', active ? 'true' : 'false');
    });
};

/**
 * Change the purpose.
 *
 * @param {HTMLElement} strip
 * @param {HTMLElement} button
 */
const changePurpose = (strip, button) => {
    const pending = new Pending('qbank_academictoolkit/purpose_strip:change');
    const click = ++clicks;
    const all = JSON.parse(strip.dataset.allfeatures || '[]');
    saved ??= strip.querySelector(`${SELECTORS.purpose}[aria-checked="true"]`)?.dataset.purpose;
    markPurpose(strip, button.dataset.purpose);
    const before = queue;
    queue = (async() => {
        await before;
        try {
            const result = await setBankPurpose(parseInt(strip.dataset.contextid, 10), button.dataset.purpose);
            saved = result.purpose;
            if (click !== clicks) {
                // Another purpose has been chosen meanwhile.
                return;
            }
            markPurpose(strip, result.purpose);
            applyFeatures(all, result.features);
            addToast(await getString('purposechanged', 'qbank_academictoolkit', button.textContent.trim()));
        } catch (error) {
            if (click === clicks) {
                markPurpose(strip, saved);
            }
            tell(error);
        } finally {
            pending.resolve();
        }
    })();
};

/**
 * Initialise every strip on the page (once).
 */
export const init = () => {
    if (document.body.dataset.qbatStrip) {
        return;
    }
    document.body.dataset.qbatStrip = '1';

    document.addEventListener('click', (e) => {
        const button = e.target.closest(SELECTORS.purpose);
        if (button && !button.disabled && button.getAttribute('aria-checked') !== 'true') {
            changePurpose(button.closest(SELECTORS.strip), button);
        }
    });

    document.addEventListener('change', (e) => {
        const toggle = e.target.closest(SELECTORS.expandAll);
        if (!toggle) {
            return;
        }
        document.dispatchEvent(new CustomEvent('qbat:expandall', {detail: {expand: toggle.checked}}));
        setUserPreference('qbank_academictoolkit_expandall', toggle.checked ? 1 : 0).catch(tell);
    });

    const toggle = document.querySelector(SELECTORS.expandAll);
    if (toggle?.checked) {
        // Wait for the other modules to register their listeners.
        setTimeout(() => document.dispatchEvent(new CustomEvent('qbat:expandall', {detail: {expand: true}})), 0);
    }
};
