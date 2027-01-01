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
 * The pages of the toolkit, as the server prints them, for the JavaScript tests.
 *
 * @module     qbank_academictoolkit/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, refusal, server, settle, template} from './kit/moodle.mjs';

/** Name of a web service of the plugin. */
export const service = (name) => `qbank_academictoolkit_${name}`;

/** Requests of one web service so far. */
export const requests = (name) => server.requests.filter((one) => one.name === service(name));

/** Report of a question, as the server sends it to the inspector. */
export const report = (questionid, more = {}) => ({
    questionid, name: `Question ${questionid}`, version: 1, status: 'draft', isdraft: true, lintstatus: 3, badgelabel: '1 error', badgestyle: 'danger',
    issues: [0, 1].map((index) => ({code: 'imgalt', severity: 'error', style: 'danger', severitylabel: 'Error', message: `Image ${index + 1} has no text.`,
        fix: 'alttext', index, src: 'a.png'})),
    canfix: true, canapprove: true, history: [], editurl: '', outcomecode: '', canclassify: true, quizzes: 0, usagelabel: 'Used in 0 quizzes', live: 0,
    livelabel: '', hasstats: false, attempts: 0, facility: '', discrimination: '', options: [], hasoptions: false,
    outcomes: [{code: 'LO-1', description: 'p<0.05 & more', selected: false}, {code: 'LO-2', description: '', selected: false}],
    blooms: [1, 2, 3].map((level) => ({level, name: `Level ${level}`, selected: false})), ...more,
});

/** Question list with three questions, and the modules of the list. */
export const list = async(strip = {}) => {
    page(template('purpose_strip', {contextid: 55, purposes: ['general', 'highstakes_exam', 'full_suite'].map((name) => ({key: name, label: name,
        active: name === 'general'})), allfeatures: '["coverage","psychometrics"]', canconfigure: true, ...strip})
        + '<div class="qbat-feature-psychometrics d-none" id="column"></div><table><tbody>' + [1, 2, 3].map((id) => `<tr><td>${
            template('lint_badge', {questionid: id, label: 'Unchecked', style: 'secondary', status: 0})}</td><td><button data-action="qbat-xray-toggle"
                data-questionid="${id}" aria-expanded="false"></button>${template('usage_badge', {questionid: id, quizzes: 1, usagelabel: 'Used', used: true})
            }</td></tr>`).join('') + '</tbody></table>');
    for (const name of ['purpose_strip', 'inspector_drawer', 'xray']) {
        (await load(name)).init();
    }
};

/** Exam assembler. */
export const assembler = async(more = {}) => {
    page(template('assembler', {actionurl: '/assemble', sesskey: 'key', hasblueprints: true, hasquizzes: true,
        blueprints: [{id: 8, name: 'Final <b>A & B</b>', rulecount: 1, questioncount: 5, rulesjson: JSON.stringify([{label: 'Saved', categoryid: 4, subcategories: false,
            outcomecode: 'LO-1', bloomlevels: [2], count: 5, mark: 2, cooldown_days: 30, excludetriage: true}])}],
        quizzes: [{cmid: 4, name: 'Midterm', disabled: false}],
        config: JSON.stringify({contextid: 55, cooldown: 180, categories: [{id: 4, name: 'p<0.05'}], outcomes: ['LO-1'],
            blooms: [{level: 1, name: 'Remember'}, {level: 2, name: 'Understand'}], draft: null, ...more})}));
    server.answers({[service('get_pool_depth')]: ({rules}) => ({errors: [], rules: JSON.parse(rules).map((rule, index) => ({index, requested: rule.count,
        eligible: 20, state: 'healthy', relaxdays: -1, relaxeligible: 0}))})});
    (await load('blueprint_builder')).init('#qbat-assembler');
    await settle();
};

/** Variant Studio with two placeholders. */
export const studio = async(more = {}) => {
    page(template('variant_studio', {name: 'Ohm', questiontext: '<p>R = {{r}}, I = {{i}}</p>', hastokens: true, tokens: [{name: 'r'}, {name: 'i'}], tokensjson: '["r","i"]',
        maxrows: 100, draftjson: '[]', sesskey: 'key', actionurl: '/mint', targetcategory: 'Variants', ...more}));
    server.answers({'core_session_touch': true});
    await (await load('variant_studio')).init('#qbat-variant-studio');
    await settle();
};

/** Counts how often a form leaves the page, as a browser does when nobody holds it back. */
export const sent = () => {
    const forms = [];
    globalThis.window.addEventListener('submit', (e) => {
        if (!e.defaultPrevented) {
            forms.push(Object.fromEntries(new globalThis.window.FormData(e.target)));
        }
    });
    return forms;
};

/** The person has logged in again in another tab: the old key is refused, and the page would be printed with a new one. */
export const newLogin = (user = 3) => {
    server.state = 'ok';
    Object.entries({...server.list}).forEach(([name, answer]) => {
        server.list[name] = (args) => {
            if (globalThis.stubsOfMoodle('core/config').sesskey !== 'newkey') {
                throw refusal('invalidsesskey', 'Your session has most likely timed out. Please log in again.');
            }
            return typeof answer === 'function' ? answer(args) : answer;
        };
    });
    server.answers({'page.php': `<script>M.cfg = {"sesskey":"newkey","userId":${user}}</script>`});
};

/** An answer that the test sends when it wants to. */
export const held = () => {
    const one = {};
    one.promise = new Promise((resolve, reject) => Object.assign(one, {resolve, reject}));
    return one;
};
