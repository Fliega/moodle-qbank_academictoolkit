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
 * The exam assembler and the Variant Studio: nothing that was typed may get lost.
 *
 * @module     qbank_academictoolkit/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {load, page, refusal, seen, send, server, settle, text, type} from './kit/moodle.mjs';
import {assembler, newLogin, requests, sent, service, studio} from './site.mjs';

const find = (selector) => document.querySelector(selector);
const field = (name, rule = 0) => document.querySelectorAll(`[data-field="${name}"]`)[rule];
const grid = () => [...document.querySelectorAll('[data-region="qbat-grid-body"] tr')].map((tr) => [...tr.querySelectorAll('input')].map((one) => one.value));
const problem = () => find('[data-region="qbat-grid-errors"]').textContent;
const fill = async(...rows) => {
    for (let n = grid().length; n < rows.length; n++) {
        find('[data-action="qbat-add-row"]').click();
    }
    document.querySelectorAll('[data-region="qbat-grid-body"] tr').forEach((tr, n) => tr.querySelectorAll('input').forEach((one, col) => type(one, rows[n][col])));
    await settle();
};
const paste = async(words) => {
    send(find('[data-region="qbat-grid-body"] input') ?? find('[data-region="qbat-grid-body"]'), 'paste', {clipboardData: {getData: () => words}});
    await settle();
};

/** Two seconds and more go by. */
const later = async(run) => {
    mock.timers.enable({apis: ['Date'], now: Date.now() + 3000});
    await run();
    mock.timers.reset();
};

test('a blueprint is sent once, with what was typed', async() => {
    await assembler();
    const forms = sent();
    type(find('#qbat-bp-name'), 'Midterm p<0.05');
    type(field('count'), '7');
    type(field('label'), 'A & B');
    find('button[value="save"]').click();
    find('button[value="save"]').click();
    await settle();
    assert.equal(forms.length, 1);
    assert.equal(forms[0].name, 'Midterm p<0.05');
    const [rule] = JSON.parse(forms[0].rules);
    assert.deepEqual([rule.count, rule.label, rule.cooldown_days], [7, 'A & B', 180]);
});

test('a blueprint waits for the server, and goes on after a new login with the new key', async() => {
    for (const state of ['refused', 'down', 'garbage', 'loggedout']) {
        await assembler();
        const forms = sent();
        type(find('#qbat-bp-name'), 'Midterm');
        server.state = state;
        find('button[value="save"]').click();
        await settle();
        assert.deepEqual(forms, [], state);
        assert.equal(find('[data-region="qbat-errors"]').textContent, text(state === 'loggedout' ? 'errorsignedout' : 'errorunreachable'));
        server.state = 'ok';
        if (state === 'loggedout') {
            newLogin();
        }
        find('button[value="save"]').click();
        await settle();
        assert.equal(forms.length, 1, state);
        assert.equal(forms[0].sesskey, state === 'loggedout' ? 'newkey' : 'key');
    }
});

test('rules that are added and removed quickly keep their order and their values', async() => {
    await assembler();
    type(field('label'), 'First');
    find('[data-action="qbat-add-rule"]').click();
    find('[data-action="qbat-add-rule"]').click();
    await settle();
    type(field('label', 1), 'Second');
    type(field('label', 2), 'Third');
    document.querySelectorAll('[data-action="qbat-remove-rule"]')[1].click();
    await settle();
    assert.deepEqual([0, 1].map((n) => field('label', n).value), ['First', 'Third']);
    assert.equal(document.querySelectorAll('[data-region="qbat-rule"]').length, 2);
});

test('a saved blueprint is opened with all values', async() => {
    await assembler();
    find('[data-action="qbat-load-blueprint"]').click();
    await settle();
    assert.equal(find('#qbat-bp-name').value, 'Final <b>A & B</b>');
    assert.deepEqual(['label', 'categoryid', 'outcomecode', 'count', 'mark', 'cooldown_days'].map((name) => field(name).value), ['Saved', '4', 'LO-1', '5', '2', '30']);
    assert.ok(field('excludetriage').checked && !field('subcategories').checked && field('bloom', 1).checked);
    find('[data-action="qbat-new-blueprint"]').click();
    await settle();
    assert.equal(find('[data-region="qbat-blueprint-id"]').value, '0');
});

test('a table from a spreadsheet keeps quotes, line breaks and empty fields', async() => {
    page();
    const {parseTable} = await load('variant_studio');
    assert.deepEqual(parseTable('\uFEFFr,i\r\n"1,5","say ""x"""\r\n\r\n2,"two\nlines"\n'), [['r', 'i'], ['1,5', 'say "x"'], ['2', 'two lines']]);
    assert.deepEqual(parseTable('r;i\n1,5;2'), [['r', 'i'], ['1,5', '2']]);
    assert.deepEqual(parseTable('5" pipe\t3\n6" pipe\t'), [['5" pipe', '3'], ['6" pipe', '']]);
    assert.deepEqual(parseTable(' \n\n'), []);
});

test('pasted rows replace the empty first row, and a header puts the columns in order', async() => {
    await studio();
    await paste('{{i}}\tr\n1\t10\n2\t20');
    assert.deepEqual(grid(), [['10', '1'], ['20', '2']]);
    await paste('30\t3\n40\t4');
    assert.deepEqual(grid().at(-1), ['40', '4']);
    assert.equal(find('[data-region="qbat-mint"]').textContent, 'Create 4 variants');
});

test('a table that is too long is refused before it replaces anything', async() => {
    await studio({maxrows: 3});
    await fill(['10', '1']);
    assert.equal(find('[data-region="qbat-mint"]').textContent, 'Create 1 variant');
    const upload = find('[data-action="qbat-upload-csv"]');
    upload.files = [{text: async() => 'r,i\n1,1\n2,2\n3,3\n4,4'}];
    send(upload, 'change');
    await settle();
    assert.deepEqual(grid(), [['10', '1']]);
    assert.equal(problem(), text('varianttoomanyrows', undefined, 3));
    upload.files = [{text: async() => 'r,i\n1,1\n2,2'}];
    send(upload, 'change');
    await settle();
    assert.deepEqual(grid(), [['1', '1'], ['2', '2']]);
});

test('rows and their fields have the right number after quick clicks and a removal', async() => {
    await studio();
    find('[data-action="qbat-add-row"]').click();
    find('[data-action="qbat-add-row"]').click();
    await settle();
    const names = () => [...document.querySelectorAll('[data-region="qbat-grid-body"] tr')].map((tr) => `${tr.querySelector('.qbat-rownum').textContent} ${
        tr.querySelector('input').getAttribute('aria-label')} ${tr.querySelector('button').getAttribute('aria-label')}`);
    const expected = (count) => Array.from({length: count}, (none, n) => `${n + 1} Row ${n + 1}, r Remove row ${n + 1}`);
    assert.deepEqual(names(), expected(3));
    document.querySelectorAll('[data-action="qbat-remove-row"]')[0].click();
    await settle();
    assert.deepEqual(names(), expected(2));
});

test('variants are created once, and only when the page can be left', async() => {
    for (const state of ['refused', 'down', 'loggedout']) {
        await studio();
        const forms = sent();
        await fill(['10', 'A & B'], ['20', 'p<0.05']);
        server.state = state;
        find('[data-region="qbat-mint"]').click();
        await settle();
        assert.deepEqual(forms, []);
        assert.equal(problem(), text(state === 'loggedout' ? 'errorsignedout' : 'errorunreachable'));
        assert.equal(grid().length, 2, state);
        server.state = 'ok';
        if (state === 'loggedout') {
            newLogin();
        }
        find('[data-region="qbat-mint"]').click();
        find('[data-region="qbat-mint"]').click();
        await settle();
        assert.equal(forms.length, 1);
        assert.equal(forms[0].sesskey, state === 'loggedout' ? 'newkey' : 'key');
        assert.deepEqual(JSON.parse(forms[0].table), {header: ['r', 'i'], rows: [['10', 'A & B'], ['20', 'p<0.05']]});
    }
});

test('after a stopped sending the variants can be sent again', async() => {
    await studio();
    const forms = sent();
    await fill(['10', '1']);
    find('[data-region="qbat-mint"]').click();
    await settle();
    await later(async() => {
        find('[data-region="qbat-mint"]').click();
        await settle();
    });
    assert.equal(problem(), text('errorvariantssent'));
    assert.equal(forms.length, 1);
    find('[data-region="qbat-mint"]').click();
    await settle();
    assert.equal(forms.length, 2);
});

test('a table that the server has refused is shown again', async() => {
    await studio({draftjson: '[["10","<b>1</b>"],["20","2"]]'});
    assert.deepEqual(grid(), [['10', '<b>1</b>'], ['20', '2']]);
    assert.equal(document.querySelectorAll('.qbat-studio b').length, 0);
    assert.ok(!find('[data-region="qbat-mint"]').disabled);
});

test('a refusal of the depth service is shown beside the rules', async() => {
    await assembler();
    server.answers({[service('get_pool_depth')]: refusal('nopermissions', 'You may not plan exams here.')});
    type(find('#qbat-bp-name'), 'Midterm');
    find('button[value="save"]').click();
    await settle();
    assert.equal(find('[data-region="qbat-errors"]').textContent, 'You may not plan exams here.');
    assert.equal(seen.exceptions.length, 0);
    assert.ok(requests('get_pool_depth').length);
});
