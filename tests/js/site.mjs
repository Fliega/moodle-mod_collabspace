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
 * A Moodle site with one workspace for the JavaScript tests: its web service, its page and the database of the browser.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, server, settle, template, texts} from './kit/moodle.mjs';

// An open workspace asks the server again and again. That must not keep the tests running.
for (const name of ['setInterval', 'setTimeout']) {
    const real = globalThis[name];
    globalThis[name] = (...all) => real(...all).unref();
}

export const SYNC = 'mod_collabspace_sync';
export const ANNA = 3;
export const BEN = 4;

const shown = Object.fromEntries(Object.entries(texts).filter(([key]) => key.startsWith('ui_')).map(([key, value]) => [key.slice(3), value]));
const person = (id, name, colour) => ({id, name, initials: name[0], picture: '', colour});

/** The real Yjs, as the page loads it. */
export const core = async() => {
    globalThis.window ??= globalThis;
    globalThis.document ??= {};
    if (!core.lib) {
        await import('../../thirdparty/build/core.js');
        core.lib = globalThis.window.modCollabspaceLib.core;
    }
    return core.lib;
};

/** State of a workspace as the server reports it. */
export const info = (more = {}) => ({edit: true, frozen: false, closed: false, shown: false, phase: 2, roomphase: 2, phaseend: 0, timelock: 0, now: 0,
    spotlight: null, roles: [], ...more});

/** Values of the page. */
export const config = (more = {}) => ({lib: 'https://moodle.test/lib/', version: '1', texts: shown, cmid: 7, contextid: 9, room: 5, name: 'Team A & B', mode: 'doc', view: 'edit',
    embed: false, user: ANNA, template: false, facilitates: false, grades: false, spotlights: false, starts: false, owner: true, handin: true, assign: false, jigsaw: false,
    tutor: false, tutorready: false, python: true, media: 'https://moodle.test/media/', maxpicture: 3145728, interval: 2000, rtc: null, info: info(),
    people: [person(ANNA, 'Anna Muster', 0), person(BEN, '<img src=x onerror=alert(1)>', 1)],
    members: [person(ANNA, 'Anna Muster', 0), person(BEN, '<img src=x onerror=alert(1)>', 1)], owners: [], policy: '', feedback: [], criteria: [], versions: [],
    links: {login: 'https://moodle.test/login/index.php', pdf: 'https://moodle.test/export.php?format=pdf'}, lang: 'en', ...more});

/** The workspace on the server: takes over each change once and gives out the steps. */
export class Room {
    constructor({Y}) {
        this.Y = Y;
        this.doc = new Y.Doc();
        this.steps = [];
        this.info = info();
        this.peers = [];
        this.status = null;
    }
    write(update) {
        const before = this.Y.encodeStateVector(this.doc).join();
        this.Y.applyUpdate(this.doc, update);
        if (before !== this.Y.encodeStateVector(this.doc).join()) {
            this.steps.push(Buffer.from(update).toString('base64'));
        }
    }
    answer(args) {
        let status = 'none';
        if (args.update) {
            status = this.status ?? 'saved';
            if (status === 'saved') {
                this.write(Buffer.from(args.update, 'base64'));
            }
        }
        return {status, missing: [], steps: this.steps.slice(args.seq), seq: this.steps.length, more: false, peers: this.peers, people: [], owners: [], cards: [],
            info: JSON.stringify(this.info)};
    }
    text() {
        return this.doc.getText('text').toString();
    }
}

/** The database of the browser. It survives a new page, unless a test empties it. */
export const database = new Map();
const indexedDB = {open() {
    const request = {};
    const table = {
        getAllKeys: ({low, high}) => ({result: [...database.keys()].filter((key) => key >= low && key <= high)}),
        getAll: ({low, high}) => ({result: [...database].filter(([key]) => key >= low && key <= high).map(([, value]) => value)}),
        put: (value, key) => ({result: database.set(key, value)}),
        'delete': (key) => ({result: database.delete(key)}),
    };
    request.result = {transaction: () => {
        const transaction = {objectStore: () => table};
        queueMicrotask(() => queueMicrotask(() => transaction.oncomplete()));
        return transaction;
    }};
    queueMicrotask(() => request.onsuccess());
    return request;
}};

/** A new page, with a server that has one workspace. */
export const open = async(html = '') => {
    const lib = await core();
    page(html, {url: 'https://moodle.test/mod/collabspace/view.php?id=7'});
    globalThis.window.modCollabspaceLib = {core: lib};
    globalThis.window.indexedDB = indexedDB;
    globalThis.IDBKeyRange = {bound: (low, high) => ({low, high})};
    const room = new Room(lib);
    server.answers({[SYNC]: (args) => room.answer(args)});
    (await load('lib')).setup(config());
    return room;
};

/** The exchange of one page with the workspace. */
export const connect = async(more = {}) => {
    const {default: Session} = await load('sync');
    return new Session(config(more), await core());
};

/** Hides or shows the tab. */
export const hide = (on) => {
    Object.defineProperty(document, 'hidden', {configurable: true, value: on});
    document.dispatchEvent(new Event('visibilitychange'));
};

/** The page that Moodle sends after a new login. */
export const signedin = (key, user = ANNA) => `<script>M.cfg = {"sesskey":"${key}","userId":${user}};</script>`;

/** Says that the files of the plugin are there. */
export const arrive = (name = 'load') => document.head.querySelectorAll('script').forEach((script) => {
    if (!script.isdone) {
        script.isdone = true;
        script.dispatchEvent(new Event(name));
    }
});

/** Opens the page of a workspace with an editor that only remembers what it is told. */
export const show = async(stub, more = {}) => {
    const mode = {calls: [], formats: {md: () => undefined}, needs: 'Select something', place: {anchor: {from: 1}, quote: 'quoted'},
        anchor: () => mode.place, reveal: () => true, mark: () => undefined, refresh: () => undefined, authors: () => undefined, viewport: () => ({}), follow: () => undefined,
        placeOf: () => null, pointOf: () => null, setEditable: (on) => mode.calls.push(on)};
    stub('mod_collabspace/mode_doc', {create: async(place) => Object.assign(mode, place)});
    const values = config(more);
    document.body.innerHTML = template('workspace', {config: JSON.stringify(values), mode: 'doc', name: values.name});
    const root = document.querySelector('[id^="csp-"]');
    const started = (await load('workspace')).init(root.id);
    await settle();
    arrive();
    await settle();
    await started;
    return {root, mode, session: mode.session};
};

/** A button by its visible or spoken name. */
export const named = (root, name) => [...root.querySelectorAll('button, a')].find((one) => (one.getAttribute('aria-label') ?? one.textContent).trim() === name);
