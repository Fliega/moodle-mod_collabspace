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
 * The class view and the replay of a teacher, with outages and an ended login.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, seen, server, settle, stub, template, texts} from './kit/moodle.mjs';
import {arrive, config, hide, named, open, signedin} from './site.mjs';

const OVERVIEW = 'mod_collabspace_overview';
const ACTION = 'mod_collabspace_room_action';
const entry = (room, name, more = {}) => ({room, name, url: 'https://moodle.test/' + room, online: 1, members: [{name: '<b>Ann</b>', initials: 'A', online: true, share: 50}], more: 0,
    flags: 0, shown: false, frozen: false, stalled: false, edited: 1, together: null, preview: '<p>Text</p>', ...more});
const pass = async(time) => {
    mock.timers.tick(time);
    await settle();
};
const begin = async() => {
    await open();
    mock.timers.enable({apis: ['setTimeout']});
    const rooms = [entry(1, 'Team A & B'), entry(2, 'Team C')];
    server.answers({[OVERVIEW]: () => ({rooms: JSON.stringify(rooms)}), [ACTION]: {info: '{}'}});
    document.body.innerHTML = template('overview', {config: JSON.stringify({...config(), rooms, groups: true, spotlights: true, urls: {}})});
    const root = document.querySelector('.csp-class');
    (await load('overview')).init(root.id);
    return {root, rooms};
};

afterEach(() => mock.timers.reset());

test('names are shown as they are', async() => {
    const {root} = await begin();
    assert.deepEqual([...root.querySelectorAll('.csp-room h3')].map((one) => one.textContent), ['Team A & B', 'Team C']);
    assert.match(root.querySelector('.csp-members').textContent, /<b>Ann<\/b>/);
});

test('the spotlight is marked although the list was loaded anew while the server answered', async() => {
    const {root} = await begin();
    let free;
    server.answers({[ACTION]: () => new Promise((resolve) => {
        free = () => resolve({info: '{}'});
    })});
    named(root, texts.ui_spotlight).click();
    await pass(8000);
    free();
    await settle();
    assert.deepEqual([...root.querySelectorAll('.csp-room')].map((one) => Boolean(one.querySelector('.csp-chip-live'))), [true, false]);
});

test('an outage is named, and the figures come back by themselves', async() => {
    const {root, rooms} = await begin();
    server.state = 'down';
    await pass(8000);
    assert.equal(root.querySelector('.csp-classhead [role=status]').textContent, texts.ui_noconnection);
    server.state = 'ok';
    rooms.push(entry(3, 'Team D'));
    await pass(20000);
    assert.equal(root.querySelectorAll('.csp-room').length, 3);
    assert.equal(root.querySelector('.csp-classhead [role=status]').textContent, '');
});

test('after an ended login the view goes on as soon as the teacher is back', async() => {
    const {root, rooms} = await begin();
    server.state = 'loggedout';
    await pass(8000);
    assert.equal(root.querySelector('.csp-classhead [role=status]').textContent, texts.ui_ended);
    const before = server.requests.length;
    await pass(60000);
    hide(true);
    await pass(60000);
    assert.equal(server.requests.length, before);
    server.state = 'ok';
    server.answers({'view.php': signedin('new')});
    rooms.pop();
    hide(false);
    await settle();
    assert.equal(root.querySelectorAll('.csp-room').length, 1);
});

test('a window beside the one with the login goes on when somebody clicks into it', async() => {
    await begin();
    server.state = 'loggedout';
    await pass(8000);
    server.state = 'ok';
    server.requests.length = 0;
    window.dispatchEvent(new Event('focus'));
    window.dispatchEvent(new Event('focus'));
    await settle();
    assert.equal(server.named(OVERVIEW).length, 1);
});

test('going back and forth between tabs does not add requests', async() => {
    await begin();
    for (let i = 0; i < 5; i++) {
        hide(true);
        hide(false);
    }
    await settle();
    server.requests.length = 0;
    await pass(8000);
    assert.equal(server.named(OVERVIEW).length, 1);
});

test('a replay that cannot be loaded says so', async() => {
    for (const fault of ['script', 'server']) {
        await open();
        stub('mod_collabspace/mode_doc', {});
        server.answers({mod_collabspace_history: {steps: [], versions: [], more: false}});
        server.state = fault === 'server' ? 'down' : 'ok';
        document.body.innerHTML = template('replay', {config: JSON.stringify(config({view: 'replay'})), mode: 'doc', back: '#', name: 'A'});
        const root = document.querySelector('.csp-replay');
        const done = (await load('replay')).init(root.id);
        await settle();
        arrive(fault === 'script' ? 'error' : 'load');
        await done;
        assert.equal(root.querySelector('[data-region=loading]').textContent, texts.ui_startfailed);
        assert.equal(seen.pending.length, 0);
    }
});
