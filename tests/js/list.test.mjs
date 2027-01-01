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
 * The question list: purpose of the bank, X-Ray rows and the list of quizzes.
 *
 * @module     qbank_academictoolkit/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, refusal, seen, server, settle, text} from './kit/moodle.mjs';
import {held, list, requests, service} from './site.mjs';

const purpose = (name) => document.querySelector(`[data-purpose="${name}"]`);
const chosen = () => document.querySelector('[data-purpose][aria-checked="true"]').dataset.purpose;
const toggle = (id) => document.querySelector(`[data-action="qbat-xray-toggle"][data-questionid="${id}"]`);
const xray = (questionid) => ({questionid, qtypename: 'Multiple choice', defaultmark: '1', questiontext: '<p>Which law?</p>', generalfeedback: '', hasanswers: false,
    hasstats: false, attempts: 0, answers: []});

test('the purpose changes the columns at once', async() => {
    await list();
    server.answers({[service('set_bank_purpose')]: ({purpose: name}) => ({purpose: name, features: ['psychometrics'], locked: false})});
    purpose('highstakes_exam').click();
    await settle();
    assert.equal(chosen(), 'highstakes_exam');
    assert.ok(!document.getElementById('column').classList.contains('d-none'));
    assert.deepEqual(requests('set_bank_purpose')[0].args, {contextid: 55, purpose: 'highstakes_exam'});
    purpose('highstakes_exam').click();
    await settle();
    assert.equal(requests('set_bank_purpose').length, 1, 'the purpose that is set already');
});

test('of two quick clicks the last purpose wins, here and on the server', async() => {
    await list();
    const first = held();
    server.answers({[service('set_bank_purpose')]: ({purpose: name}) => (name === 'highstakes_exam' ? first.promise : {purpose: name, features: ['coverage']})});
    purpose('highstakes_exam').click();
    purpose('full_suite').click();
    await settle();
    first.resolve({purpose: 'highstakes_exam', features: ['psychometrics']});
    await settle();
    assert.deepEqual(requests('set_bank_purpose').map((one) => one.args.purpose), ['highstakes_exam', 'full_suite']);
    assert.equal(chosen(), 'full_suite');
    assert.ok(document.getElementById('column').classList.contains('d-none'));
});

test('a refused purpose goes back to the one that is stored', async() => {
    await list();
    server.answers({[service('set_bank_purpose')]: ({purpose: name}) => (name === 'full_suite' ? refusal('errorprofilelocked', 'Locked') : {purpose: name, features: []})});
    purpose('highstakes_exam').click();
    purpose('full_suite').click();
    await settle();
    assert.equal(chosen(), 'highstakes_exam');
    assert.equal(seen.exceptions.length, 1);
});

test('an X-Ray row opens, closes and opens again with one request', async() => {
    await list();
    server.answers({[service('get_xray')]: ({questionid}) => xray(questionid)});
    for (const open of [true, false, true]) {
        toggle(1).click();
        await settle();
        assert.equal(toggle(1).getAttribute('aria-expanded'), String(open));
        assert.equal(document.getElementById('qbat-xray-1').classList.contains('d-none'), !open);
    }
    assert.equal(requests('get_xray').length, 1);
});

test('closing an X-Ray row that is still loading leaves it closed', async() => {
    await list();
    server.answers({[service('get_xray')]: ({questionid}) => xray(questionid)});
    toggle(1).click();
    toggle(1).click();
    await settle();
    assert.equal(document.querySelectorAll('#qbat-xray-1').length, 1);
    assert.ok(document.getElementById('qbat-xray-1').classList.contains('d-none'));
    assert.equal(toggle(1).getAttribute('aria-expanded'), 'false');
});

test('opening all rows during an outage shows one message, not one for each question', async() => {
    await list();
    server.state = 'refused';
    const all = document.querySelector('[data-action="qbat-expand-all"]');
    all.checked = true;
    choose(all, all.value);
    await settle(40);
    assert.deepEqual([...document.querySelectorAll('.qbat-notice')].map((one) => one.textContent), [text('errorunreachable')]);
    document.querySelector('.qbat-notice .btn-close').click();
    assert.equal(document.querySelectorAll('.qbat-notice').length, 0);
    assert.equal(document.querySelectorAll('.qbat-xray-row').length, 0);
    assert.deepEqual(seen.preferences, [['qbank_academictoolkit_expandall', 1]]);
});

test('switching "open all" off again stops the rows that are still to come', async() => {
    await list();
    const first = held();
    server.answers({[service('get_xray')]: ({questionid}) => (questionid === 1 ? first.promise : xray(questionid))});
    const all = document.querySelector('[data-action="qbat-expand-all"]');
    for (const on of [true, false]) {
        all.checked = on;
        choose(all, all.value);
        await settle();
    }
    first.resolve(xray(1));
    await settle(40);
    assert.equal(document.querySelectorAll('[aria-expanded="true"]').length, 0);
    assert.equal(requests('get_xray').length, 1);
});

test('two clicks on the usage open one list, with names as text', async() => {
    await list();
    server.answers({[service('get_usage')]: {quizzes: [{cmid: 4, name: '<b>Law</b> & order', course: 'A & B', window: '', live: 0, url: '#'}], hidden: 2, hiddenlabel: '2 more'}});
    const badge = document.querySelector('[data-action="qbat-show-usage"]');
    badge.click();
    badge.click();
    await settle();
    assert.equal(seen.modals.length, 1);
    assert.equal(seen.modals[0].root.querySelector('td').textContent, '<b>Law</b> & order');
    seen.modals[0].hide();
    server.answers({[service('get_usage')]: {quizzes: [], hidden: 1, hiddenlabel: '1 more quiz that you cannot open.'}});
    badge.click();
    await settle();
    const shown = seen.modals[1].root.textContent;
    assert.ok(shown.includes('1 more quiz') && !shown.includes(text('notused')), shown);
});
