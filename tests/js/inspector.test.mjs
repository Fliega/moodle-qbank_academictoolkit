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
 * The inspector beside the question list: reviews, outcomes, alternative texts and the keyboard.
 *
 * @module     qbank_academictoolkit/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, refusal, seen, send, server, settle, text, type} from './kit/moodle.mjs';
import {held, list, newLogin, report, requests, service} from './site.mjs';

const find = (selector) => document.querySelector(selector);
const badge = (id) => find(`.qbat-lint-badge[data-questionid="${id}"]`);
const comment = (id) => find(`#qbat-comment-${id}`);
const name = () => find('.qbat-drawer h3')?.textContent;
const notice = () => [...document.querySelectorAll('.qbat-notice')].map((one) => one.textContent).join('|');
const click = async(selector) => {
    (typeof selector === 'string' ? find(selector) : selector).click();
    await settle();
};
const open = async(id = 1, answers = {}) => {
    await list();
    server.answers({[service('get_lint_report')]: ({questionid}) => report(questionid), ...answers});
    await click(badge(id));
};

test('the inspector shows the texts of people as text', async() => {
    const nasty = '<img src=x onerror=alert(1)> A & B';
    await open(1, {[service('get_lint_report')]: report(1, {name: nasty, history: [{decision: 'Returned', user: nasty, time: 'now', comment: nasty}]})});
    assert.equal(name(), nasty);
    assert.equal(document.querySelectorAll('.qbat-drawer img[onerror]').length, 0);
    assert.ok(find('.qbat-drawer').textContent.includes('p<0.05 & more'));
    assert.equal(badge(1).textContent, '1 error');
});

test('two quick clicks open one inspector with the second question', async() => {
    await list();
    const first = held();
    server.answers({[service('get_lint_report')]: ({questionid}) => (questionid === 1 ? first.promise : report(questionid))});
    badge(1).click();
    badge(2).click();
    await settle();
    assert.equal(document.querySelectorAll('.qbat-drawer').length, 1);
    assert.equal(name(), 'Question 2');
    first.resolve(report(1));
    await settle();
    assert.equal(name(), 'Question 2', 'the late answer of the first question');
    assert.equal(seen.exceptions.length, 0);
});

test('an approval never hits the question before while the next one is loading', async() => {
    const next = held();
    await open(1, {[service('get_lint_report')]: ({questionid}) => (questionid === 1 ? report(1) : next.promise),
        [service('review_item')]: ({questionid}) => report(questionid)});
    key(document.body, 'j');
    await settle();
    key(document.body, 'a', {altKey: true});
    await settle();
    assert.deepEqual(requests('review_item'), []);
    next.resolve(report(2));
    await settle();
    key(document.body, 'a', {altKey: true});
    await settle();
    assert.deepEqual(requests('review_item').map((one) => one.args.questionid), [2]);
});

test('J and K go through the list and round its ends, also in a hurry', async() => {
    await open(1);
    key(document.body, 'j');
    key(document.body, 'j');
    await settle();
    assert.equal(name(), 'Question 3');
    key(document.body, 'j');
    await settle();
    assert.equal(name(), 'Question 1');
    key(document.body, 'k');
    await settle();
    assert.equal(name(), 'Question 3');
    key(comment(3), 'j');
    await settle();
    assert.equal(name(), 'Question 3', 'a letter in the comment is a letter');
});

test('a comment stays while other things of the question are saved', async() => {
    await open(1, {
        [service('set_classification')]: () => report(1, {outcomecode: 'LO-1'}),
        [service('quickfix_alt_text')]: () => report(1, {issues: [report(1).issues[1]]}),
    });
    type(comment(1), 'Check the units & p<0.05');
    type(find('#qbat-alt-1-1'), 'Second chart');
    choose(find('#qbat-outcome-1'), 'LO-1');
    await settle();
    assert.equal(comment(1).value, 'Check the units & p<0.05');
    type(find('#qbat-alt-1-0'), 'First chart');
    send(find('.qbat-quickfix'), 'submit');
    send(find('.qbat-quickfix'), 'submit');
    await settle();
    assert.equal(requests('quickfix_alt_text').length, 1, 'two clicks');
    assert.equal(find('#qbat-alt-1-1').value, 'Second chart');
    assert.equal(comment(1).value, 'Check the units & p<0.05');
    key(comment(1), 'Escape');
    await click(badge(1));
    assert.equal(comment(1).value, 'Check the units & p<0.05', 'after closing');
});

test('a comment is kept when the review cannot be sent, and gone when it was', async() => {
    for (const state of ['refused', 'down', 'loggedout']) {
        await open(1, {[service('review_item')]: ({questionid}) => report(questionid)});
        type(comment(1), 'Fix the units');
        server.state = state;
        await click('[data-action="qbat-return"]');
        assert.equal(notice(), text(state === 'loggedout' ? 'errorsignedout' : 'errorunreachable'));
        assert.equal(comment(1).value, 'Fix the units', state);
        assert.deepEqual(seen.signin, []);
        if (state === 'loggedout') {
            newLogin();
        }
        server.state = 'ok';
        await click('[data-action="qbat-return"]');
        assert.deepEqual(requests('review_item').at(-1).args, {questionid: 1, decision: 'return', comment: 'Fix the units'});
        assert.equal(name(), 'Question 2', 'goes on with the next one');
        assert.equal(notice(), '', 'the message goes away by itself');
        await click(badge(1));
        assert.equal(comment(1).value, '');
    }
});

test('two clicks on Approve send one decision, and returning needs a comment', async() => {
    await open(1, {[service('review_item')]: ({questionid}) => report(questionid)});
    await click('[data-action="qbat-return"]');
    assert.ok(comment(1).classList.contains('is-invalid'));
    assert.deepEqual(seen.toasts.at(-1), {message: text('errorcommentrequired'), type: 'warning'});
    find('[data-action="qbat-approve"]').click();
    find('[data-action="qbat-approve"]').click();
    await settle();
    assert.equal(requests('review_item').length, 1);
});

test('whoever goes on by hand is not thrown back by the answer of a review', async() => {
    const answer = held();
    await open(1, {[service('review_item')]: () => answer.promise});
    find('[data-action="qbat-approve"]').click();
    await settle();
    await click(badge(3));
    answer.resolve(report(1, {badgelabel: 'Pass', badgestyle: 'success'}));
    await settle();
    assert.equal(name(), 'Question 3');
    assert.equal(badge(1).textContent, 'Pass');
});

test('the last of several quick choices is the last one on the server', async() => {
    const first = held();
    const level = (chosen) => report(1, {blooms: report(1).blooms.map((one) => ({...one, selected: one.level === chosen}))});
    await open(1, {[service('set_classification')]: ({bloomlevel}) => (bloomlevel === 1 ? first.promise : level(bloomlevel))});
    find('[data-level="1"]').click();
    find('[data-level="2"]').click();
    await settle();
    assert.equal(requests('set_classification').length, 1, 'one after the other');
    first.resolve(level(1));
    await settle();
    assert.deepEqual(requests('set_classification').map((one) => one.args.bloomlevel), [1, 2]);
    assert.equal(find('[data-level="2"]').getAttribute('aria-checked'), 'true');
});

test('a choice that was refused is not shown as saved', async() => {
    await open(1, {[service('set_classification')]: refusal('nopermissions', 'No')});
    choose(find('#qbat-outcome-1'), 'LO-2');
    await settle();
    assert.equal(find('#qbat-outcome-1').value, '');
    assert.equal(seen.exceptions.length, 1);
});

test('closing goes back to the badge of the question', async() => {
    await open(2);
    assert.equal(document.activeElement.className, 'qbat-drawer shadow');
    key(document.body, 'Escape');
    assert.ok(find('.qbat-drawer').hidden);
    assert.equal(document.activeElement.dataset.questionid, '2');
});

test('the tabs work with the arrow keys and stay when the next question comes', async() => {
    await open(1);
    const tab = () => find('[role="tab"][aria-selected="true"]');
    key(tab(), 'End');
    assert.equal(tab().dataset.tab, 'stats');
    key(tab(), 'ArrowRight');
    assert.equal(tab().dataset.tab, 'audit');
    key(tab(), 'ArrowRight');
    await click(badge(2));
    assert.equal(tab().dataset.tab, 'classify');
    assert.ok(!find('[data-panel="classify"]').hidden);
});

test('without the connection the inspector closes with a message', async() => {
    await open(1);
    server.state = 'refused';
    await click(badge(2));
    assert.ok(find('.qbat-drawer').hidden);
    assert.equal(notice(), text('errorunreachable'));
});
