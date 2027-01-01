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
 * The exchange with the server: nothing that somebody has written may get lost or be stored twice.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, refusal, server, settle} from './kit/moodle.mjs';
import {BEN, config, connect, core, database, hide, open, signedin, SYNC} from './site.mjs';

/** Starts a session with timers that the test moves on. */
const begin = async(more) => {
    const room = await open();
    mock.timers.enable({apis: ['setTimeout']});
    const session = await connect(more);
    await session.start();
    return {room, session, text: session.doc.getText('text')};
};
const pass = async(time) => {
    mock.timers.tick(time);
    await settle();
};

beforeEach(() => database.clear());
afterEach(() => mock.timers.reset());

test('a lost answer: the change is sent again and is there once', async() => {
    const {room, session, text} = await begin();
    server.answers({[SYNC]: (args) => {
        room.answer(args);
        throw new TypeError('Failed to fetch');
    }});
    text.insert(0, 'p<0.05');
    await pass(500);
    assert.equal(session.state, 'offline');
    assert.equal(session.unsaved(), true);
    server.answers({[SYNC]: (args) => room.answer(args)});
    await pass(10000);
    assert.equal(session.state, 'saved');
    assert.equal(room.text(), 'p<0.05');
    assert.equal(text.toString(), 'p<0.05');
    assert.equal(room.steps.length, 1);
});

test('what is written while a request is under way is sent with the next one', async() => {
    const {room, session, text} = await begin();
    let free;
    server.answers({[SYNC]: async(args) => {
        await new Promise((resolve) => {
            free = resolve;
        });
        return room.answer(args);
    }});
    text.insert(0, 'One');
    await pass(500);
    text.insert(3, ' two');
    server.answers({[SYNC]: (args) => room.answer(args)});
    free();
    await settle();
    assert.equal(session.state, 'saving');
    await pass(3000);
    assert.equal(room.text(), 'One two');
    assert.equal(session.state, 'saved');
});

test('two people change the same place during an outage and have the same text afterwards', async() => {
    const {room, session, text} = await begin();
    const {Y} = await core();
    text.insert(0, 'Sorting');
    await pass(500);
    server.state = 'down';
    text.insert(7, ' takes time');
    await pass(500);
    const ben = new Y.Doc();
    Y.applyUpdate(ben, Y.encodeStateAsUpdate(room.doc));
    ben.getText('text').insert(7, ' is easy');
    room.write(Y.encodeStateAsUpdate(ben));
    server.state = 'ok';
    await pass(10000);
    assert.equal(text.toString(), room.text());
    assert.match(room.text(), /takes time/);
    assert.match(room.text(), /is easy/);
    assert.equal(session.unsaved(), false);
});

test('a busy server does not end the saving', async() => {
    const {room, session, text} = await begin();
    server.answers({[SYNC]: refusal('busy', 'The workspace is busy')});
    text.insert(0, 'Kept');
    await pass(500);
    assert.equal(session.state, 'offline');
    server.answers({[SYNC]: (args) => room.answer(args)});
    await pass(10000);
    assert.equal(room.text(), 'Kept');
});

test('whoever is removed from the group is told so, and the page stops asking', async() => {
    const {session, text} = await begin();
    server.answers({[SYNC]: refusal('requireloginerror', 'Activity is hidden')});
    text.insert(0, 'Too late');
    await pass(500);
    assert.deepEqual([session.state, session.reason], ['refused', 'Activity is hidden']);
    assert.equal(session.unsaved(), true);
    const before = server.requests.length;
    await pass(120000);
    assert.equal(server.requests.length, before);
    assert.equal(database.size, 1, 'The text is still in the browser');
});

test('an ended login: a hidden tab is silent, and saves when somebody comes back', async() => {
    const {room, session, text} = await begin();
    server.state = 'loggedout';
    text.insert(0, 'Before lunch');
    await pass(500);
    assert.equal(session.state, 'ended');
    hide(true);
    const before = server.requests.length;
    for (let i = 0; i < 20; i++) {
        await pass(15000);
    }
    assert.equal(server.requests.length, before, 'Requests would disturb the login in the other tab');
    server.state = 'ok';
    server.answers({'view.php': signedin('new')});
    hide(false);
    await pass(0);
    assert.equal(session.state, 'saved');
    assert.equal(room.text(), 'Before lunch');
});

test('a window beside the one with the login is silent, and goes on when somebody clicks into it', async() => {
    const {room, text} = await begin();
    server.state = 'loggedout';
    text.insert(0, 'Side by side');
    await pass(500);
    const before = server.requests.length;
    await pass(120000);
    assert.equal(server.requests.length, before, 'Each request would start a session of its own');
    server.state = 'ok';
    window.dispatchEvent(new Event('focus'));
    await pass(0);
    assert.equal(room.text(), 'Side by side');
});

test('a silent server does not stop the exchange for ever', async() => {
    const {room, session, text} = await begin();
    server.state = 'hanging';
    text.insert(0, 'Slow');
    await pass(500);
    assert.equal(session.state, 'saving');
    await pass(20000);
    assert.equal(session.state, 'offline');
    server.state = 'ok';
    await pass(10000);
    assert.equal(room.text(), 'Slow');
});

for (const state of ['down', 'loggedout', 'refused']) {
    test(`server ${state} at the start: nobody gets an empty workspace to write in`, async() => {
        await open();
        const session = await connect();
        server.state = state;
        await assert.rejects(session.start());
    });
}

test('an access that is refused at the start does not open an empty workspace', async() => {
    await open();
    server.answers({[SYNC]: refusal('nopermissions', 'No')});
    await assert.rejects((await connect()).start());
});

test('a crash during an outage: the next page saves the text, and only once', async() => {
    const {room, text} = await begin();
    server.state = 'refused';
    text.insert(0, 'Written offline');
    await pass(500);
    assert.equal(database.size, 1);
    server.state = 'ok';
    const next = await connect();
    await next.start();
    assert.equal(next.recovered, true);
    assert.equal(room.text(), 'Written offline');
    assert.equal(database.size, 0);
    assert.equal(next.doc.getText('text').toString(), 'Written offline');
});

test('a text of the last visit that the server refuses is reported', async() => {
    const {room, text} = await begin();
    server.state = 'refused';
    text.insert(0, 'Too late');
    await pass(500);
    server.state = 'ok';
    room.status = 'refused';
    const next = await connect();
    await next.start();
    assert.deepEqual([next.lost, next.recovered], [true, false]);
    assert.equal(database.size, 0);
});

test('a text of the last visit waits while the workspace can only be read', async() => {
    const {text} = await begin();
    server.state = 'refused';
    text.insert(0, 'Handed in by a colleague');
    await pass(500);
    server.state = 'ok';
    const reading = {...config().info, edit: false};
    await (await connect({info: reading})).start();
    assert.equal(database.size, 1);
});

test('changes of somebody who has left the page without saving are handed in by the others', async() => {
    const {room, session, text} = await begin();
    const gaps = [];
    server.answers({[SYNC]: (args) => {
        gaps.push(args.relay);
        return args.update && !args.relay ? {...room.answer({...args, update: ''}), status: 'missing', missing: [{client: 99, clock: 0}]} : room.answer(args);
    }});
    text.insert(0, 'On top of it');
    await pass(500);
    for (let i = 0; i < 6; i++) {
        await pass(3000);
    }
    assert.equal(gaps.includes(true), true);
    assert.equal(room.text(), 'On top of it');
    assert.equal(session.unsaved(), false);
});

test('a cursor of another browser cannot bring a name of its own or break the page', async() => {
    const {room, session} = await begin();
    room.peers = [{client: 50, user: BEN, edit: true, teacher: false, state: '{"user":{"name":"Director"},"view":{}}', messages: []},
        {client: 51, user: BEN, edit: true, teacher: false, state: 'null', messages: []}, {client: 52, user: BEN, edit: true, teacher: false, state: '{broken', messages: []}];
    await session.round();
    assert.equal(session.awareness.getStates().get(50).user.id, BEN);
    assert.notEqual(session.awareness.getStates().get(50).user.name, 'Director');
    assert.equal(session.awareness.getStates().has(51), false);
});

test('leaving the page sends the last words, which a new page does not send again', async() => {
    const {room, session, text} = await begin();
    text.insert(0, 'Last words');
    window.dispatchEvent(new Event('pagehide'));
    await settle();
    assert.equal(room.text(), 'Last words');
    assert.equal(server.requests.at(-1).args.leave, true);
    assert.equal(database.size, 0);
    assert.equal(session.closed, true);
});

test('a broken message of another browser is ignored', async() => {
    const {session} = await begin();
    const {default: Mesh} = await load('rtc');
    globalThis.RTCPeerConnection = class {};
    const mesh = new Mesh(session, {servers: [], voice: false});
    for (const data of ['null', '7', '{', '{"kind":"offer"}', '{"sdp":5}']) {
        await mesh.receive({client: 1, data});
    }
    for (const data of ['null', '{', new ArrayBuffer(0), new ArrayBuffer(5)]) {
        assert.doesNotThrow(() => mesh.incoming(1, {}, data));
    }
});
