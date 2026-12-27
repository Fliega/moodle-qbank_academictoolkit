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
 * Slide-over inspector: lint findings with quick fixes, review decisions and keyboard triage.
 *
 * Keys while the drawer is open: J next item, K previous item, Alt+A approve, Alt+R return, Esc close.
 *
 * @module     qbank_academictoolkit/inspector_drawer
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getLintReport, quickfixAltText, reviewItem, setClassification} from './repository';
import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {prefetchStrings} from 'core/prefetch';

const SELECTORS = {
    open: '[data-action="qbat-open-inspector"]',
    badge: '.qbat-lint-badge',
};

let drawer = null;
let current = null;
let opener = null;
let activeTab = 'audit';
let deciding = false;

/**
 * Create the drawer element once.
 *
 * @returns {HTMLElement}
 */
const getDrawer = async() => {
    if (drawer) {
        return drawer;
    }
    drawer = document.createElement('aside');
    drawer.className = 'qbat-drawer shadow';
    drawer.setAttribute('role', 'dialog');
    drawer.setAttribute('aria-modal', 'false');
    drawer.setAttribute('aria-label', await getString('inspector', 'qbank_academictoolkit'));
    drawer.tabIndex = -1;
    drawer.hidden = true;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close qbat-drawer-close';
    close.setAttribute('aria-label', await getString('closebuttontitle', 'core'));
    close.addEventListener('click', () => closeDrawer());
    const body = document.createElement('div');
    body.className = 'qbat-drawer-body';
    body.setAttribute('aria-live', 'polite');
    drawer.append(close, body);
    document.body.appendChild(drawer);
    drawer.addEventListener('submit', onSubmit);
    drawer.addEventListener('click', onClick);
    drawer.addEventListener('change', (e) => {
        const select = e.target.closest('[data-action="qbat-set-outcome"]');
        if (select) {
            classify(select.value, null);
        }
    });
    drawer.addEventListener('keydown', onTabKey);
    return drawer;
};

/**
 * Question ids of the lint badges on the page, in list order.
 *
 * @returns {Number[]}
 */
const pageItems = () => [...document.querySelectorAll(SELECTORS.badge)]
    .filter((b) => b.offsetParent !== null)
    .map((b) => parseInt(b.dataset.questionid, 10));

/**
 * Render a report into the drawer and update the row badge.
 *
 * @param {Object} report
 */
const showReport = async(report) => {
    const items = pageItems();
    const pos = items.indexOf(report.questionid);
    report.position = pos >= 0 ? `${pos + 1} / ${items.length}` : '';
    const html = await Promise.resolve(Templates.render('qbank_academictoolkit/inspector', report));
    drawer.querySelector('.qbat-drawer-body').innerHTML = html;
    current = report;
    selectTab(activeTab, false);
    document.querySelectorAll(`${SELECTORS.badge}[data-questionid="${report.questionid}"]`).forEach(async(badge) => {
        const newbadge = await Promise.resolve(Templates.render('qbank_academictoolkit/lint_badge', {
            questionid: report.questionid, label: report.badgelabel, style: report.badgestyle, status: report.lintstatus,
        }));
        badge.outerHTML = newbadge;
    });
};

/**
 * Show one tab of the inspector.
 *
 * @param {String} name audit, classify or stats
 * @param {Boolean} focus move focus to the tab
 */
const selectTab = (name, focus) => {
    activeTab = name;
    drawer.querySelectorAll('[data-region="qbat-tabs"] [role="tab"]').forEach((tab) => {
        const selected = tab.dataset.tab === name;
        tab.classList.toggle('active', selected);
        tab.setAttribute('aria-selected', selected ? 'true' : 'false');
        tab.tabIndex = selected ? 0 : -1;
        if (selected && focus) {
            tab.focus();
        }
    });
    drawer.querySelectorAll('[data-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.panel !== name;
    });
};

/**
 * Save outcome or Bloom level of the current item.
 *
 * @param {String|null} outcomecode null keeps the outcome
 * @param {Number|null} bloomlevel null keeps the level
 */
const classify = async(outcomecode, bloomlevel) => {
    if (!current?.canclassify) {
        return;
    }
    const pending = new Pending('qbank_academictoolkit/inspector:classify');
    try {
        await showReport(await setClassification(current.questionid, outcomecode, bloomlevel));
        addToast(await getString('classified', 'qbank_academictoolkit'));
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Open the drawer for a question.
 *
 * @param {Number} questionid
 */
const openFor = async(questionid) => {
    const pending = new Pending('qbank_academictoolkit/inspector:open');
    try {
        await getDrawer();
        drawer.hidden = false;
        document.body.classList.add('qbat-drawer-open');
        drawer.querySelector('.qbat-drawer-body').textContent = await getString('loading', 'core');
        await showReport(await getLintReport(questionid));
        drawer.focus();
    } catch (error) {
        closeDrawer();
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Close the drawer and return focus.
 */
const closeDrawer = () => {
    if (!drawer || drawer.hidden) {
        return;
    }
    drawer.hidden = true;
    document.body.classList.remove('qbat-drawer-open');
    current = null;
    (opener?.isConnected ? opener : document.querySelector(SELECTORS.badge))?.focus();
};

/**
 * Move to the next or previous item of the list.
 *
 * @param {Number} step
 */
const move = (step) => {
    const items = pageItems();
    if (!current || !items.length) {
        return;
    }
    const pos = items.indexOf(current.questionid);
    const next = items[(pos + step + items.length) % items.length];
    openFor(next);
};

/**
 * Approve or return the current item.
 *
 * @param {String} decision approve or return
 */
const decide = async(decision) => {
    if (!current?.canapprove || deciding) {
        return;
    }
    const comment = drawer.querySelector('[data-region="qbat-comment"]')?.value.trim() ?? '';
    if (decision === 'return' && comment === '') {
        const field = drawer.querySelector('[data-region="qbat-comment"]');
        field?.classList.add('is-invalid');
        field?.focus();
        addToast(await getString('errorcommentrequired', 'qbank_academictoolkit'), {type: 'warning'});
        return;
    }
    const pending = new Pending('qbank_academictoolkit/inspector:decide');
    deciding = true;
    try {
        const report = await reviewItem(current.questionid, decision, comment);
        await showReport(report);
        addToast(await getString(decision === 'approve' ? 'approved' : 'returned', 'qbank_academictoolkit'));
        move(1);
    } catch (error) {
        Notification.exception(error);
    } finally {
        deciding = false;
        pending.resolve();
    }
};

/**
 * Quick fix form submitted.
 *
 * @param {Event} e
 */
const onSubmit = async(e) => {
    const form = e.target.closest('.qbat-quickfix');
    if (!form || !current) {
        return;
    }
    e.preventDefault();
    const input = form.querySelector('input[name="alttext"]');
    if (!input.value.trim()) {
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        input.focus();
        return;
    }
    const pending = new Pending('qbank_academictoolkit/inspector:fix');
    try {
        const report = await quickfixAltText(current.questionid, parseInt(form.dataset.index, 10), input.value.trim());
        await showReport(report);
        addToast(await getString('fixapplied', 'qbank_academictoolkit'));
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Clicks inside the drawer.
 *
 * @param {Event} e
 */
const onClick = (e) => {
    const tab = e.target.closest('[data-region="qbat-tabs"] [role="tab"]');
    const bloom = e.target.closest('[data-action="qbat-set-bloom"]');
    if (tab) {
        selectTab(tab.dataset.tab, true);
    } else if (bloom) {
        const level = parseInt(bloom.dataset.level, 10);
        // Clicking the selected level again clears it.
        classify(null, bloom.getAttribute('aria-checked') === 'true' ? 0 : level);
    } else if (e.target.closest('[data-action="qbat-approve"]')) {
        decide('approve');
    } else if (e.target.closest('[data-action="qbat-return"]')) {
        decide('return');
    }
};

/**
 * Arrow keys move between tabs, as in the ARIA tabs pattern.
 *
 * @param {KeyboardEvent} e
 */
const onTabKey = (e) => {
    const tab = e.target.closest('[data-region="qbat-tabs"] [role="tab"]');
    if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) {
        return;
    }
    e.preventDefault();
    const tabs = [...drawer.querySelectorAll('[data-region="qbat-tabs"] [role="tab"]')];
    const pos = tabs.indexOf(tab);
    let next = pos;
    if (e.key === 'ArrowRight') {
        next = (pos + 1) % tabs.length;
    } else if (e.key === 'ArrowLeft') {
        next = (pos - 1 + tabs.length) % tabs.length;
    } else {
        next = e.key === 'Home' ? 0 : tabs.length - 1;
    }
    selectTab(tabs[next].dataset.tab, true);
};

/**
 * Keyboard triage.
 *
 * @param {KeyboardEvent} e
 */
const onKey = (e) => {
    if (!drawer || drawer.hidden) {
        return;
    }
    const typing = e.target.closest('input, textarea, select, [contenteditable="true"]');
    if (e.key === 'Escape') {
        closeDrawer();
    } else if (e.altKey && (e.key === 'a' || e.key === 'A' || e.code === 'KeyA')) {
        e.preventDefault();
        decide('approve');
    } else if (e.altKey && (e.key === 'r' || e.key === 'R' || e.code === 'KeyR')) {
        e.preventDefault();
        decide('return');
    } else if (!typing && !e.altKey && !e.ctrlKey && !e.metaKey && (e.key === 'j' || e.key === 'k')) {
        e.preventDefault();
        move(e.key === 'j' ? 1 : -1);
    }
};

/**
 * Initialise once per page.
 */
export const init = () => {
    if (document.body.dataset.qbatInspector) {
        return;
    }
    document.body.dataset.qbatInspector = '1';
    prefetchStrings('qbank_academictoolkit', ['inspector', 'approved', 'returned', 'fixapplied', 'errorcommentrequired',
        'classified']);
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest(SELECTORS.open);
        if (trigger && !(drawer && drawer.contains(trigger))) {
            e.preventDefault();
            opener = trigger;
            openFor(parseInt(trigger.dataset.questionid, 10));
        }
    });
    document.addEventListener('keydown', onKey);
};
