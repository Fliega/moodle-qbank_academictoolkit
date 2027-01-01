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
 * Exam blueprint builder with a live pool depth meter per rule.
 *
 * @module     qbank_academictoolkit/blueprint_builder
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable camelcase */
// The keys of a rule are the names the web service expects.

import {getPoolDepth} from './repository';
import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString, getStrings} from 'core/str';

/** @type {number} Time in milliseconds after which another click means that the sending was stopped. */
const RESEND_AFTER = 2000;

let root = null;
let config = {};
let rules = [];
let timer = null;
let lastrequest = 0;
let lastrender = 0;
let sent = false;
let senttime = 0;
let checked = false;
let lastdepth = [];

/**
 * A new rule with defaults.
 *
 * @returns {Object}
 */
const newRule = () => ({label: '', categoryid: 0, subcategories: true, outcomecode: '', bloomlevels: [], count: 10, mark: 1,
    cooldown_days: config.cooldown, excludetriage: false});

/**
 * Render every rule.
 */
const renderRules = async() => {
    const pending = new Pending('qbank_academictoolkit/blueprint_builder:render');
    const container = root.querySelector('[data-region="qbat-rules"]');
    const number = ++lastrender;
    const html = await Promise.all(rules.map((rule, index) => Promise.resolve(Templates.render(
        'qbank_academictoolkit/blueprint_rule', {
            index,
            number: index + 1,
            label: rule.label,
            count: rule.count,
            mark: rule.mark,
            cooldown: rule.cooldown_days,
            subcategories: rule.subcategories,
            excludetriage: rule.excludetriage,
            categories: config.categories.map((c) => ({...c, selected: c.id === Number(rule.categoryid)})),
            outcomes: config.outcomes.map((code) => ({code, selected: code === rule.outcomecode})),
            blooms: config.blooms.map((b) => ({...b, checked: rule.bloomlevels.includes(b.level)})),
        }))));
    pending.resolve();
    if (number !== lastrender) {
        // The rules have changed while the templates were loading.
        return;
    }
    container.innerHTML = html.join('');
    refresh();
};

/**
 * Read a rule back from its fieldset.
 *
 * @param {HTMLElement} fieldset
 * @returns {Object}
 */
const readRule = (fieldset) => {
    const value = (field) => fieldset.querySelector(`[data-field="${field}"]`);
    return {
        label: value('label').value,
        categoryid: parseInt(value('categoryid').value, 10) || 0,
        subcategories: value('subcategories').checked,
        outcomecode: value('outcomecode').value,
        bloomlevels: [...fieldset.querySelectorAll('[data-field="bloom"]:checked')].map((b) => parseInt(b.value, 10)),
        count: parseInt(value('count').value, 10) || 0,
        mark: parseFloat(value('mark').value) || 0,
        cooldown_days: value('cooldown_days').value === '' ? config.cooldown : parseInt(value('cooldown_days').value, 10),
        excludetriage: value('excludetriage').checked,
    };
};

/**
 * Validate counts inline and update the total line.
 *
 * @returns {Boolean} valid
 */
const validate = async() => {
    let valid = rules.length > 0;
    const [badcount, total] = await getStrings([
        {key: 'blueprintbadcount', component: 'qbank_academictoolkit', param: 200},
        {key: 'blueprinttotal', component: 'qbank_academictoolkit', param: {
            rules: rules.length, questions: rules.reduce((sum, r) => sum + (r.count || 0), 0),
            marks: rules.reduce((sum, r) => sum + (r.count || 0) * (r.mark || 1), 0)}},
    ]);
    root.querySelectorAll('[data-region="qbat-rule"]').forEach((fieldset, i) => {
        if (!rules[i]) {
            // Removed a moment ago, the page follows.
            return;
        }
        const input = fieldset.querySelector('[data-field="count"]');
        const ok = rules[i].count >= 1 && rules[i].count <= 200;
        input.classList.toggle('is-invalid', !ok);
        input.setAttribute('aria-invalid', ok ? 'false' : 'true');
        fieldset.querySelector('.invalid-feedback').textContent = ok ? '' : badcount;
        valid = valid && ok;
    });
    root.querySelector('[data-region="qbat-total"]').textContent = total;
    await updateSummary();
    return valid;
};

/**
 * Update the summary card: fillable questions, marks and cognitive balance.
 *
 * Rules without Bloom levels are counted as "any level"; a rule with several levels
 * spreads its questions evenly over them.
 *
 * @param {Array|null} results pool depth per rule, null to keep the last known
 */
const updateSummary = async(results = null) => {
    if (results) {
        lastdepth = results;
    }
    const requested = rules.reduce((sum, r) => sum + (r.count || 0), 0);
    const fillable = rules.reduce((sum, r, i) => {
        const depth = lastdepth.find((d) => d.index === i);
        return sum + (depth ? Math.min(depth.eligible, r.count || 0) : 0);
    }, 0);
    const marks = rules.reduce((sum, r) => sum + (r.count || 0) * (r.mark || 1), 0);
    const bands = {lower: 0, middle: 0, higher: 0, any: 0};
    rules.forEach((r) => {
        const levels = (r.bloomlevels || []).map((l) => parseInt(l, 10));
        if (!levels.length) {
            bands.any += r.count || 0;
            return;
        }
        levels.forEach((level) => {
            const upper = level <= 4 ? 'middle' : 'higher';
            const band = level <= 2 ? 'lower' : upper;
            bands[band] += (r.count || 0) / levels.length;
        });
    });
    const pct = (n) => requested ? Math.round(100 * n / requested) : 0;
    const balance = await getString('summarybalancevalue', 'qbank_academictoolkit', {
        lower: pct(bands.lower), middle: pct(bands.middle), higher: pct(bands.higher), any: pct(bands.any)});
    const ring = root.querySelector('[data-region="qbat-ring"]');
    ring.style.setProperty('--qbat-fill', String(requested ? Math.round(100 * fillable / requested) : 0));
    root.querySelector('[data-region="qbat-ring-value"]').textContent = `${fillable} / ${requested}`;
    root.querySelector('[data-region="qbat-summary-marks"]').textContent = String(marks);
    root.querySelector('[data-region="qbat-summary-balance"]').textContent = balance;
};

/**
 * Render the meter of each rule.
 *
 * @param {Array} results
 */
const showDepth = async(results) => {
    const fieldsets = root.querySelectorAll('[data-region="qbat-rule"]');
    for (const result of results) {
        const meter = fieldsets[result.index]?.querySelector('[data-region="qbat-meter"]');
        if (!meter) {
            continue;
        }
        const text = await getString('pooldepth_' + result.state, 'qbank_academictoolkit',
            {requested: result.requested, eligible: result.eligible});
        const style = {'healthy': 'success', 'tight': 'warning', 'short': 'danger'}[result.state];
        const width = Math.min(100, result.requested ? Math.round(100 * result.eligible / (result.requested * 2)) : 0);
        meter.innerHTML = '';
        const bar = document.createElement('div');
        bar.className = 'progress mb-1';
        bar.style.height = '6px';
        bar.setAttribute('role', 'progressbar');
        bar.setAttribute('aria-label', text);
        bar.setAttribute('aria-valuenow', String(width));
        bar.setAttribute('aria-valuemin', '0');
        bar.setAttribute('aria-valuemax', '100');
        const fill = document.createElement('div');
        fill.className = `progress-bar bg-${style}`;
        fill.style.width = `${width}%`;
        bar.appendChild(fill);
        const label = document.createElement('span');
        label.className = `small text-${style === 'warning' ? 'body' : style}`;
        label.textContent = text;
        meter.append(bar, label);
        if (result.relaxdays >= 0) {
            const relax = document.createElement('button');
            relax.type = 'button';
            relax.className = 'btn btn-link btn-sm p-0 ms-2';
            relax.dataset.action = 'qbat-relax';
            relax.dataset.days = result.relaxdays;
            relax.textContent = await getString('relaxcooldown', 'qbank_academictoolkit',
                {days: result.relaxdays, eligible: result.relaxeligible});
            meter.appendChild(relax);
        }
    }
};

/**
 * Say what is wrong beside the rules.
 *
 * @param {String} message
 */
const showProblem = (message) => {
    const errors = root.querySelector('[data-region="qbat-errors"]');
    errors.classList.remove('d-none');
    errors.textContent = message;
};

/**
 * Ask the server for pool depth, debounced.
 */
const refresh = () => {
    clearTimeout(timer);
    validate();
    timer = setTimeout(async() => {
        if (!rules.length) {
            return;
        }
        const pending = new Pending('qbank_academictoolkit/blueprint_builder:depth');
        const number = ++lastrequest;
        const errors = root.querySelector('[data-region="qbat-errors"]');
        try {
            const quiz = parseInt(root.querySelector('[data-region="qbat-quiz"]').value, 10) || 0;
            const result = await getPoolDepth(config.contextid, rules, quiz);
            if (number !== lastrequest) {
                // A later change is on its way, this answer is out of date.
                return;
            }
            await showDepth(result.rules);
            await updateSummary(result.rules);
            errors.classList.toggle('d-none', !result.errors.length);
            errors.textContent = result.errors.map((e) => e.message).join(' ');
        } catch (error) {
            // The rules on the page are not saved yet: say what is wrong beside them instead of covering them.
            showProblem(error.message);
        } finally {
            pending.resolve();
        }
    }, 400);
};

/**
 * Check the form before it is sent.
 *
 * @param {SubmitEvent} e
 */
const onSubmit = async(e) => {
    if (checked) {
        checked = false;
        return;
    }
    const button = e.submitter;
    const action = button?.value;
    e.preventDefault();
    root.querySelector('[data-region="qbat-rules-json"]').value = JSON.stringify(rules);
    const name = root.querySelector('[data-region="qbat-blueprint-name"]');
    const quiz = root.querySelector('[data-region="qbat-quiz"]');
    name.classList.remove('is-invalid');
    quiz.classList.remove('is-invalid');
    if (!rules.length || rules.some((r) => r.count < 1 || r.count > 200)) {
        Notification.addNotification({message: await getString('blueprintnorules', 'qbank_academictoolkit'), type: 'error'});
        return;
    }
    if (action === 'save' && !name.value.trim()) {
        name.classList.add('is-invalid');
        name.focus();
        Notification.addNotification({message: await getString('errorblueprintname', 'qbank_academictoolkit'), type: 'error'});
        return;
    }
    if (action === 'assemble' && quiz.value === '0') {
        quiz.classList.add('is-invalid');
        quiz.focus();
        Notification.addNotification({message: await getString('errorchoosequiz', 'qbank_academictoolkit'), type: 'error'});
        return;
    }
    // A second click while the server works would add a second set of questions to the quiz. When the page is still here
    // after a while, the sending was probably stopped: say so, and let the next click send it again.
    if (sent) {
        if (senttime && Date.now() - senttime > RESEND_AFTER) {
            sent = false;
            showProblem(await getString('errorsentalready', 'qbank_academictoolkit'));
            root.querySelector('[data-region="qbat-errors"]').scrollIntoView({block: 'nearest'});
        }
        return;
    }
    sent = true;
    senttime = 0;
    // Sending the form leaves the page. Ask first: without a session or connection the rules would be gone.
    const pending = new Pending('qbank_academictoolkit/blueprint_builder:submit');
    try {
        const result = await getPoolDepth(config.contextid, rules, parseInt(quiz.value, 10) || 0);
        if (result.errors.length) {
            throw new Error(result.errors.map((error) => error.message).join(' '));
        }
        checked = true;
        senttime = Date.now();
        e.target.requestSubmit(button);
    } catch (error) {
        sent = false;
        showProblem(error.message);
        root.querySelector('[data-region="qbat-errors"]').scrollIntoView({block: 'nearest'});
    } finally {
        pending.resolve();
    }
};

/**
 * Initialise the builder.
 *
 * @param {String} selector root element
 */
export const init = (selector) => {
    root = document.querySelector(selector);
    if (!root) {
        return;
    }
    config = JSON.parse(root.dataset.config);
    rules = [newRule()];
    if (config.draft) {
        rules = config.draft.rules.length ? config.draft.rules : rules;
        root.querySelector('[data-region="qbat-blueprint-id"]').value = config.draft.blueprintid;
        root.querySelector('[data-region="qbat-blueprint-name"]').value = config.draft.name;
        const quiz = root.querySelector('[data-region="qbat-quiz"]');
        quiz.value = config.draft.quizcmid;
        quiz.value = quiz.selectedOptions[0]?.disabled ? 0 : quiz.value || 0;
    }
    renderRules();
    window.addEventListener('pageshow', () => {
        sent = false;
    });

    root.addEventListener('input', (e) => {
        const fieldset = e.target.closest('[data-region="qbat-rule"]');
        if (fieldset) {
            rules[parseInt(fieldset.dataset.index, 10)] = readRule(fieldset);
            refresh();
        }
    });
    root.addEventListener('change', (e) => {
        if (e.target.closest('[data-region="qbat-quiz"]')) {
            refresh();
            return;
        }
        const fieldset = e.target.closest('[data-region="qbat-rule"]');
        if (fieldset) {
            rules[parseInt(fieldset.dataset.index, 10)] = readRule(fieldset);
            refresh();
        }
    });
    root.addEventListener('click', (e) => {
        const target = e.target.closest('[data-action]');
        if (!target) {
            return;
        }
        const action = target.dataset.action;
        if (action === 'qbat-add-rule') {
            rules.push(newRule());
            renderRules();
        } else if (action === 'qbat-remove-rule') {
            rules.splice(parseInt(target.closest('[data-region="qbat-rule"]').dataset.index, 10), 1);
            renderRules();
        } else if (action === 'qbat-relax') {
            const fieldset = target.closest('[data-region="qbat-rule"]');
            fieldset.querySelector('[data-field="cooldown_days"]').value = target.dataset.days;
            rules[parseInt(fieldset.dataset.index, 10)] = readRule(fieldset);
            refresh();
        } else if (action === 'qbat-load-blueprint') {
            rules = JSON.parse(target.dataset.rules || '[]');
            root.querySelector('[data-region="qbat-blueprint-id"]').value = target.dataset.id;
            root.querySelector('[data-region="qbat-blueprint-name"]').value = target.dataset.name;
            renderRules();
        } else if (action === 'qbat-new-blueprint') {
            rules = [newRule()];
            root.querySelector('[data-region="qbat-blueprint-id"]').value = '0';
            root.querySelector('[data-region="qbat-blueprint-name"]').value = '';
            renderRules();
        }
    });
    root.querySelector('[data-region="qbat-blueprint-form"]').addEventListener('submit', onSubmit);
};
