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
 * Requests of the plugin: an outage, an ended session, a new login in another tab, and dialogs that save something.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, send, server, settle, texts} from './kit/moodle.mjs';
import {arrive, BEN, config, open, signedin} from './site.mjs';

const NAME = 'mod_collabspace_overview';
const start = async() => {
    await open();
    return load('lib');
};
/** Refuses the old key and accepts the new one. */
const session = (list = {}) => {
    const keys = [];
    const fetched = globalThis.fetch;
    globalThis.fetch = (address, options) => {
        const key = /sesskey=(\w+)/.exec(address)?.[1];
        if (key) {
            keys.push(key);
        }
        return fetched(address, options);
    };
    server.answers({[NAME]: () => (keys.at(-1) === 'new' ? {rooms: '[]'} : refusal('invalidsesskey')), 'view.php': signedin('new'), ...list});
    return keys;
};

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`server ${state}: the request counts as an outage`, async() => {
        const {call} = await start();
        server.state = state;
        await assert.rejects(call(NAME, {}), {kind: 'offline', message: texts.ui_noconnection});
    });
}

test('an empty answer is an outage, not a fault of the script', async() => {
    const {call} = await start();
    globalThis.fetch = async() => ({ok: true, json: async() => []});
    await assert.rejects(call(NAME, {}), {kind: 'offline'});
});

test('a silent server is given up after 20 seconds', async() => {
    const {call} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const failed = assert.rejects(call(NAME, {}), {kind: 'offline'});
    await settle();
    mock.timers.tick(20000);
    await failed;
});

test('the server was only busy: the request can be sent again', async() => {
    const {call} = await start();
    for (const code of ['busy', 'dmlwriteexception', 'sessionwaiterr']) {
        server.answers({[NAME]: refusal(code, 'Busy')});
        await assert.rejects(call(NAME, {}), {kind: 'offline', message: 'Busy'});
    }
});

test('a hidden activity is a refusal, not an ended session', async() => {
    const {call} = await start();
    server.answers({[NAME]: refusal('requireloginerror', 'Activity is hidden')});
    await assert.rejects(call(NAME, {}), {kind: 'refused', message: 'Activity is hidden'});
    assert.equal(server.requests.length, 1);
});

test('after a new login in another tab two requests go on, and the page is read once', async() => {
    const {call} = await start();
    const keys = session();
    assert.deepEqual(await Promise.all([call(NAME, {}), call(NAME, {})]), [{rooms: '[]'}, {rooms: '[]'}]);
    assert.deepEqual(keys, ['key', 'key', 'new', 'new']);
    assert.equal(server.named('view.php').length, 1);
});

test('a request that was refused later takes the key that another one has found', async() => {
    const {call} = await start();
    session({[NAME]: refusal('invalidsesskey')});
    const fetched = globalThis.fetch;
    globalThis.fetch = (address, options) => {
        M.cfg.sesskey = 'new';
        globalThis.fetch = fetched;
        return fetched(address, options);
    };
    server.answers({[NAME]: () => (server.named(NAME).length === 1 ? refusal('invalidsesskey') : {rooms: '[]'})});
    assert.deepEqual(await call(NAME, {}), {rooms: '[]'});
    assert.equal(server.named('view.php').length, 0);
});

for (const [what, answer] of [['somebody else is logged in', signedin('new', BEN)], ['the key is still the old one', signedin('key')], ['the login page comes', '<form>']]) {
    test(`nothing is sent again when ${what}`, async() => {
        const {call} = await start();
        const keys = session({'view.php': answer});
        await assert.rejects(call(NAME, {}), {kind: 'ended', message: texts.ui_ended});
        assert.deepEqual(keys, ['key']);
        assert.equal(M.cfg.sesskey, 'key');
    });
}

test('a server that is silent after the login has ended does not block the page', async() => {
    const {call} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    session({'view.php': () => {
        server.state = 'hanging';
        return new Promise(() => undefined);
    }});
    const fetched = globalThis.fetch;
    globalThis.fetch = (address, options) => (String(address).includes('view.php')
        ? new Promise((resolve, reject) => options?.signal?.addEventListener('abort', () => reject(new Error('aborted')))) : fetched(address, options));
    const failed = assert.rejects(call(NAME, {}), {kind: 'ended'});
    await settle();
    mock.timers.tick(20000);
    await failed;
});

test('a dialog saves once, also when Enter is pressed twice, and says what went wrong', async() => {
    const {dialog, h} = await start();
    const answers = [];
    const field = h('input');
    const done = dialog({title: 'A & <b>B</b>', body: field, confirm: 'Save', check: () => new Promise((resolve) => answers.push(resolve))});
    const box = document.querySelector('dialog');
    assert.equal(box.querySelector('h2').textContent, 'A & <b>B</b>');
    const form = box.querySelector('form');
    send(form, 'submit');
    send(form, 'submit');
    assert.equal(answers.length, 1);
    answers[0]('<i>No</i> connection');
    await settle();
    assert.equal(box.querySelector('[role=alert]').textContent, '<i>No</i> connection');
    assert.equal(box.querySelector('[role=alert]').hidden, false);
    send(form, 'submit');
    answers[1](true);
    assert.equal(await done, true);
    assert.equal(document.querySelector('dialog'), null);
});

test('a library that could not be loaded is loaded again at the next try', async() => {
    const {load: library, setup} = await start();
    setup(config());
    const first = assert.rejects(library('docx'), {message: texts.ui_loadfailed});
    arrive('error');
    await first;
    window.modCollabspaceLib.docx = {ready: true};
    const second = library('docx');
    arrive();
    assert.deepEqual(await second, {ready: true});
});

test('a message shows a name as it is', async() => {
    const {attempt} = await start();
    server.answers({[NAME]: refusal('nopermission', 'Not for <b>Ann</b>')});
    assert.equal(await attempt(NAME, {}), null);
    assert.equal(seen.toasts[0].message, 'Not for &lt;b&gt;Ann&lt;/b&gt;');
});
