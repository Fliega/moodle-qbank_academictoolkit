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
 * Requests to the server: outages, an ended login, and a new one in another tab.
 *
 * @module     qbank_academictoolkit/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, text} from './kit/moodle.mjs';
import {newLogin, service} from './site.mjs';

const fails = async(promise) => {
    try {
        await promise;
    } catch (error) {
        return error.message;
    }
    return 'no failure';
};

test('every module can be loaded', async() => {
    page();
    for (const name of modules()) {
        assert.ok(Object.keys(await load(name)).length, name);
    }
});

test('an outage is explained in words, whatever the server does', async() => {
    for (const state of ['refused', 'down', 'garbage']) {
        page();
        const {getXray} = await load('repository');
        server.state = state;
        assert.equal(await fails(getXray(1)), text('errorunreachable'), state);
    }
    page();
    const {getXray} = await load('repository');
    server.answers({[service('get_xray')]: undefined});
    globalThis.window.fetch = globalThis.fetch = async() => ({ok: true, status: 200, json: async() => []});
    assert.equal(await fails(getXray(1)), text('errorunreachable'), 'an empty answer');
});

test('a server that never answers is given up after a minute', async() => {
    page();
    const {getXray} = await load('repository');
    server.state = 'hanging';
    mock.timers.enable({apis: ['setTimeout']});
    try {
        const result = fails(getXray(1));
        await settle();
        mock.timers.tick(60000);
        assert.equal(await result, text('errorunreachable'));
    } finally {
        mock.timers.reset();
    }
});

test('an ended login says so and does not leave the page', async() => {
    page();
    const {getXray} = await load('repository');
    server.state = 'loggedout';
    assert.equal(await fails(getXray(1)), text('errorsignedout'));
    assert.deepEqual([seen.signin, seen.went], [[], []]);
});

test('after a new login of the same person, requests that failed together are all repeated', async() => {
    page('<form><input type="hidden" name="sesskey" value="key"></form>');
    const {getXray, getUsage} = await load('repository');
    server.answers({[service('get_xray')]: 'xray', [service('get_usage')]: 'usage'});
    newLogin();
    assert.deepEqual(await Promise.all([getXray(1), getUsage(1)]), ['xray', 'usage']);
    assert.equal(globalThis.document.querySelector('input').value, 'newkey', 'the forms of the page go on as well');
});

test('nothing is sent in the name of somebody else', async() => {
    page('<form><input type="hidden" name="sesskey" value="key"></form>');
    const {getXray} = await load('repository');
    server.answers({[service('get_xray')]: 'xray'});
    newLogin(7);
    assert.equal(await fails(getXray(1)), text('errorsignedout'));
    assert.equal(globalThis.stubsOfMoodle('core/config').sesskey, 'key');
    assert.equal(globalThis.document.querySelector('input').value, 'key');
});

test('a refusal of the server is shown as it is', async() => {
    page();
    const {getXray} = await load('repository');
    server.answers({[service('get_xray')]: refusal('nopermissions', 'Sorry, you cannot do that.')});
    assert.equal(await fails(getXray(1)), 'Sorry, you cannot do that.');
    assert.equal(server.requests.length, 1);
});
