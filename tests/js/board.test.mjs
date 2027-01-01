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
 * The whiteboard: shapes of several people and pictures that cannot be sent or loaded.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {config, connect, database, open} from './site.mjs';

const UPLOAD = 'mod_collabspace_upload_media';
const FILE = 'a'.repeat(40) + '.png';
const shape = (id, version, more = {}) => ({id, type: 'rectangle', version, versionNonce: version, index: 'a' + id, x: 0, ...more});

/** Opens a board. The drawing library is replaced by one that remembers what it is told. */
const board = async() => {
    const room = await open();
    globalThis.FileReader = class {
        readAsDataURL(blob) {
            this.result = `data:${blob.type};base64,iVBORw0=`;
            this.onload();
        }
    };
    globalThis.getComputedStyle = () => ({backgroundColor: 'rgb(255, 255, 255)'});
    const scene = {elements: [], added: [], properties: {}};
    const api = {addFiles: (list) => scene.added.push(...list), getSceneElementsIncludingDeleted: () => scene.elements, getAppState: () => ({}), getSceneElements: () => scene.elements,
        updateScene: ({elements}) => {
            scene.elements = elements ?? scene.elements;
        }, scrollToContent: () => undefined};
    const menu = Object.assign(() => null, {DefaultItems: {}});
    window.modCollabspaceLib.board = {
        React: {createElement: (type, properties) => ({type, properties})},
        createRoot: () => ({render: ({properties}) => {
            Object.assign(scene.properties, properties);
            properties.excalidrawAPI(api);
        }}),
        excalidraw: {Excalidraw: () => null, MainMenu: menu, WelcomeScreen: Object.assign(() => null, {Hints: {}}), CaptureUpdateAction: {}, restoreElements: (list) => list,
            reconcileElements: (own, remote) => [...own.filter((one) => !remote.some((other) => other.id === one.id)), ...remote]},
    };
    const session = await connect({mode: 'board'});
    await session.start();
    const values = config({mode: 'board'});
    const started = (await load('mode_board')).create({host: document.createElement('div'), toolbar: document.createElement('div'), session, config: values, root: document.body});
    await settle();
    document.head.querySelectorAll('script').forEach((script) => script.dispatchEvent(new Event('load')));
    const mode = await started;
    mock.timers.enable({apis: ['setTimeout']});
    const change = (elements, files = {}) => scene.properties.onChange(elements, {selectedElementIds: {}}, files);
    return {room, scene, session, mode, change};
};
const pass = async(time) => {
    mock.timers.tick(time);
    await settle(30);
};
const picture = (type = 'image/png') => ({p1: {id: 'p1', mimeType: type, dataURL: `data:${type};base64,iVBORw0KGgo=`}});
/** The page reads a dropped picture with fetch(). */
const readable = () => {
    const fetched = globalThis.fetch;
    globalThis.fetch = async(address, options) => (String(address).startsWith('data:')
        ? {ok: true, blob: async() => new Blob(['x'], {type: /data:([^;]+)/.exec(address)[1]})} : fetched(address, options));
};

beforeEach(() => database.clear());
afterEach(() => mock.timers.reset());

test('a stroke that is interrupted by an outage is complete for the others afterwards', async() => {
    const {room, change, session} = await board();
    change([shape('1', 1, {x: 1})]);
    await pass(200);
    server.state = 'down';
    change([shape('1', 2, {x: 2})]);
    await pass(200);
    change([shape('1', 3, {x: 3})]);
    await pass(1000);
    assert.equal(session.state, 'offline');
    server.state = 'ok';
    await pass(20000);
    assert.equal(room.doc.getMap('elements').get('1').x, 3);
});

test('a shape is written only when it has changed', async() => {
    const {change, session} = await board();
    let writes = 0;
    session.doc.on('update', () => writes++);
    for (let i = 0; i < 5; i++) {
        change([shape('1', 1), shape('2', 1)]);
        await pass(200);
    }
    assert.equal(writes, 1);
});

test('own strokes are kept when a shape of somebody else arrives', async() => {
    const {room, scene, change, session} = await board();
    scene.elements = [shape('1', 1)];
    change(scene.elements);
    const {Y} = session;
    const ben = new Y.Doc();
    ben.getMap('elements').set('2', shape('2', 1));
    room.write(Y.encodeStateAsUpdate(ben));
    await session.round();
    assert.deepEqual(scene.elements.map((one) => one.id).sort(), ['1', '2']);
    assert.deepEqual([...session.doc.getMap('elements').keys()].sort(), ['1', '2']);
});

test('a picture that is not allowed is refused once, not with each stroke', async() => {
    const {change} = await board();
    readable();
    for (let i = 0; i < 4; i++) {
        change([shape('1', i)], picture('image/svg+xml'));
        await pass(200);
    }
    assert.deepEqual(seen.toasts.map((one) => one.message), [texts.ui_picture_type]);
});

test('a picture the server refuses is not sent again', async() => {
    const {change} = await board();
    readable();
    server.answers({[UPLOAD]: refusal('toomanypictures', 'Too many pictures')});
    for (let i = 0; i < 4; i++) {
        change([shape('1', i)], picture());
        await pass(20000);
    }
    assert.equal(server.named(UPLOAD).length, 1);
    assert.equal(seen.toasts.length, 1);
});

test('a picture that was dropped during an outage arrives by itself, with one message', async() => {
    const {change, session} = await board();
    readable();
    server.answers({[UPLOAD]: () => {
        throw new TypeError('Failed to fetch');
    }});
    change([shape('1', 1)], picture());
    await pass(200);
    await pass(15000);
    assert.equal(seen.toasts.filter((one) => one.message === texts.ui_noconnection).length, 1);
    server.answers({[UPLOAD]: {file: FILE}});
    await pass(15000);
    assert.equal(session.doc.getMap('files').get('p1').file, FILE);
});

test('an error page is not taken for a picture, and the picture comes later', async() => {
    const {scene, session} = await board();
    const fetched = globalThis.fetch;
    let type = 'text/html';
    globalThis.fetch = async(address, options) => (String(address).includes('/media/') ? {ok: true, blob: async() => new Blob(['x'], {type})} : fetched(address, options));
    session.doc.getMap('files').set('p1', {file: FILE, mimeType: 'image/png'});
    await pass(100);
    assert.deepEqual(scene.added, []);
    type = 'image/png';
    await pass(15000);
    assert.deepEqual(scene.added.map((one) => [one.id, one.mimeType]), [['p1', 'image/png']]);
});

test('an address that is no picture of the workspace is never loaded', async() => {
    const {session} = await board();
    server.requests.length = 0;
    session.doc.getMap('files').set('p1', {file: '../../../admin/index.php'});
    session.doc.getMap('files').set('p2', {file: 'https://example.com/x.png'});
    await settle();
    assert.equal(server.requests.length, 0);
});
