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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getLintReport, quickfixAltText, reviewItem, setClassification} from './repository';
import {tell} from './request';
import Templates from 'core/templates';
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
/** @type {number|null} Question that was asked for last; its report may still be on the way. */
let wanted = null;
let opener = null;
let openerid = 0;
/** @type {Promise} Changes of outcome and level one after the other: the last click has to be the last one on the server. */
let queue = Promise.resolve();
let changes = 0;
/** @type {Map<string, string>} What somebody has typed and not sent, by the id of the field, which holds the question. */
const drafts = new Map();
let activeTab = 'audit';
let deciding = false;
let fixing = false;

/**
 * Create the drawer element once.
 *
 * @returns {HTMLElement}
 */
const getDrawer = async() => {
    const [label, closelabel] = await Promise.all([
        getString('inspector', 'qbank_academictoolkit'),
        getString('closebuttontitle', 'core'),
    ]);
    if (drawer) {
        return drawer;
    }
    drawer = document.createElement('aside');
    drawer.className = 'qbat-drawer shadow';
    drawer.setAttribute('role', 'dialog');
    drawer.setAttribute('aria-modal', 'false');
    drawer.setAttribute('aria-label', label);
    drawer.tabIndex = -1;
    drawer.hidden = true;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close qbat-drawer-close';
    close.setAttribute('aria-label', closelabel);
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
    drawer.addEventListener('input', (e) => {
        if (e.target.matches('textarea, input[type="text"]')) {
            drafts.set(e.target.id, e.target.value);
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
    updateBadges(report);
    const items = pageItems();
    const pos = items.indexOf(report.questionid);
    report.position = pos >= 0 ? `${pos + 1} / ${items.length}` : '';
    const html = await Promise.resolve(Templates.render('qbank_academictoolkit/inspector', report));
    if (wanted !== report.questionid) {
        // Somebody has gone on to another question or closed the drawer.
        return;
    }
    drawer.querySelector('.qbat-drawer-body').innerHTML = html;
    current = report;
    drawer.querySelectorAll('textarea, input[type="text"]').forEach((field) => {
        field.value = drafts.get(field.id) ?? '';
    });
    selectTab(activeTab, false);
};

/**
 * Show the result of a question in the list as well.
 *
 * @param {Object} report
 */
const updateBadges = (report) => {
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
const classify = (outcomecode, bloomlevel) => {
    if (!current?.canclassify) {
        return;
    }
    const pending = new Pending('qbank_academictoolkit/inspector:classify');
    const {questionid} = current;
    const earlier = queue;
    const change = ++changes;
    queue = (async() => {
        await earlier;
        try {
            const report = await setClassification(questionid, outcomecode, bloomlevel);
            if (change === changes) {
                await showReport(report);
            }
            addToast(await getString('classified', 'qbank_academictoolkit'));
        } catch (error) {
            if (change === changes && current?.questionid === questionid) {
                // The list shows the choice that was not saved.
                await showReport(current);
            }
            tell(error);
        } finally {
            pending.resolve();
        }
    })();
};

/**
 * Open the drawer for a question.
 *
 * @param {Number} questionid
 */
const openFor = async(questionid) => {
    const pending = new Pending('qbank_academictoolkit/inspector:open');
    wanted = questionid;
    // No decision may hit the previous question while the next one is loading.
    current = null;
    try {
        await getDrawer();
        if (wanted !== questionid) {
            return;
        }
        drawer.hidden = false;
        document.body.classList.add('qbat-drawer-open');
        drawer.querySelector('.qbat-drawer-body').textContent = await getString('loading', 'core');
        const report = await getLintReport(questionid);
        if (wanted !== questionid) {
            return;
        }
        await showReport(report);
        if (wanted === questionid) {
            drawer.focus();
        }
    } catch (error) {
        if (wanted === questionid) {
            closeDrawer();
            tell(error);
        }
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
    wanted = null;
    // The badge of the question is a new element as soon as its result was updated.
    (opener?.isConnected ? opener : document.querySelector(`${SELECTORS.badge}[data-questionid="${openerid}"]`)
        ?? document.querySelector(SELECTORS.badge))?.focus();
};

/**
 * Move to the next or previous item of the list.
 *
 * @param {Number} step
 */
const move = (step) => {
    const items = pageItems();
    if (!wanted || !items.length) {
        return;
    }
    const pos = items.indexOf(wanted);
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
    const {questionid} = current;
    try {
        const report = await reviewItem(questionid, decision, comment);
        drafts.delete(`qbat-comment-${questionid}`);
        await showReport(report);
        addToast(await getString(decision === 'approve' ? 'approved' : 'returned', 'qbank_academictoolkit'));
        if (wanted === questionid) {
            move(1);
        }
    } catch (error) {
        tell(error);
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
    if (fixing) {
        return;
    }
    const input = form.querySelector('input[name="alttext"]');
    if (!input.value.trim()) {
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        input.focus();
        return;
    }
    const pending = new Pending('qbank_academictoolkit/inspector:fix');
    fixing = true;
    try {
        const report = await quickfixAltText(current.questionid, parseInt(form.dataset.index, 10), input.value.trim());
        drafts.delete(input.id);
        await showReport(report);
        addToast(await getString('fixapplied', 'qbank_academictoolkit'));
    } catch (error) {
        tell(error);
    } finally {
        fixing = false;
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
            openerid = parseInt(trigger.dataset.questionid, 10);
            openFor(openerid);
        }
    });
    document.addEventListener('keydown', onKey);
};
