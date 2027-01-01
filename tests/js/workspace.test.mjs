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
 * The page of a workspace: what somebody sees and can do while the connection, the login or the workspace changes.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {beforeEach, test} from 'node:test';
import {refusal, seen, send, server, settle, stub, texts, type} from './kit/moodle.mjs';
import {BEN, database, info, named, open, show, signedin, SYNC} from './site.mjs';

const ACTION = 'mod_collabspace_room_action';
const HANDIN = 'mod_collabspace_export_assign';
const FEEDBACK = 'mod_collabspace_save_feedback';
const menu = (root, name) => {
    named(root, texts.ui_more).click();
    [...root.querySelectorAll('[role=menuitem]')].find((one) => one.textContent === name).click();
};
const confirm = async(root) => {
    send(root.querySelector('dialog form'), 'submit');
    await settle();
};
const banners = (root) => root.querySelector('.csp-banners').textContent;

beforeEach(() => database.clear());

test('the page shows names as they are and says that all is saved', async() => {
    const room = await open();
    room.peers = [{client: 50, user: BEN, edit: true, teacher: false, state: '{}', messages: []}];
    const {root} = await show(stub);
    assert.equal(root.querySelector('.csp-title strong').textContent, 'Team A & B');
    assert.equal(root.querySelector('.csp-status').textContent, texts.ui_state_saved);
    assert.match(root.querySelector('.csp-stack').textContent, /<img src=x onerror=alert\(1\)>/);
    assert.equal(root.querySelector('.csp-stack img'), null);
});

test('a start without a server offers to try again instead of an empty workspace', async() => {
    await open();
    server.state = 'down';
    const {root, mode} = await show(stub);
    assert.match(root.textContent, new RegExp(texts.ui_startfailed));
    assert.equal(mode.session, undefined);
    named(root, texts.ui_again).click();
    assert.deepEqual(seen.went, ['reload']);
});

test('after a new login the work goes on with one click', async() => {
    const room = await open();
    const {root, session} = await show(stub);
    server.state = 'loggedout';
    session.doc.getText('text').insert(0, 'Kept');
    await session.round();
    assert.match(banners(root), new RegExp(texts.ui_ended_text));
    named(root, texts.ui_again).click();
    await settle();
    assert.equal(seen.toasts.at(-1).message, texts.ui_ended_still);
    server.state = 'ok';
    server.answers({'view.php': signedin('new')});
    named(root, texts.ui_again).click();
    await settle();
    assert.equal(room.text(), 'Kept');
    assert.equal(banners(root), '');
});

test('a refused change is explained, and the new page tries it once more', async() => {
    const room = await open();
    const {root, session} = await show(stub);
    server.answers({[SYNC]: refusal('requireloginerror', 'Activity is hidden')});
    session.doc.getText('text').insert(0, 'Mine');
    session.keep();
    await session.round();
    assert.match(banners(root), /Activity is hidden/);
    named(root, texts.ui_reload).click();
    await settle();
    assert.deepEqual(seen.went, ['reload']);
    assert.equal(database.size, 1);
    server.answers({[SYNC]: (args) => room.answer(args)});
    await show(stub);
    assert.equal(room.text(), 'Mine');
    assert.equal(seen.toasts.at(-1).message, texts.ui_recovered);
});

test('a text that is refused for good is named at the next visit', async() => {
    const room = await open();
    const {session} = await show(stub);
    session.doc.getText('text').insert(0, 'Late');
    session.keep();
    room.status = 'refused';
    await session.round();
    await show(stub);
    assert.equal(seen.toasts.at(-1).message, texts.ui_recover_refused);
});

test('handing in waits for the last words', async() => {
    const room = await open();
    const {root, mode, session} = await show(stub);
    mode.flush = () => session.doc.getText('text').insert(0, 'Last words');
    server.answers({[HANDIN]: () => ({url: 'https://moodle.test/receipt', text: room.text()})});
    session.round();
    menu(root, texts.ui_handin);
    await confirm(root);
    assert.equal(room.text(), 'Last words');
    assert.deepEqual(seen.went, ['https://moodle.test/receipt']);
});

test('nothing is handed in or exported while a part is only in the browser', async() => {
    await open();
    const {root, session} = await show(stub);
    server.state = 'down';
    session.doc.getText('text').insert(0, 'Unsaved');
    menu(root, texts.ui_handin);
    await confirm(root);
    menu(root, texts.ui_save_pdf);
    await settle();
    assert.deepEqual(seen.went, []);
    assert.equal(seen.toasts.filter((one) => one.message === texts.ui_handin_unsaved).length, 2);
});

test('a PDF has the last words as well', async() => {
    const room = await open();
    const {root, mode, session} = await show(stub);
    let text = '';
    mode.flush = () => session.doc.getText('text').insert(0, 'Last words');
    session.round();
    window.location.assign = () => {
        text = room.text();
    };
    menu(root, texts.ui_save_pdf);
    await settle();
    assert.equal(text, 'Last words');
});

test('a colleague hands in: the editor is closed at once', async() => {
    const room = await open();
    const {root, mode, session} = await show(stub);
    room.info = info({edit: false, frozen: true});
    await session.round();
    assert.deepEqual(mode.calls, [false]);
    assert.match(banners(root), new RegExp(texts.ui_frozen_text));
    assert.equal(root.querySelector('.csp-status').textContent, texts.ui_readonly);
});

test('half-written answers in two conversations survive a change of somebody else', async() => {
    await open();
    const {root, session} = await show(stub);
    const comments = session.doc.getMap('comments');
    comments.set('c1', {text: 'First', time: 1});
    comments.set('c2', {text: 'Second', time: 2});
    named(root, texts.ui_panel_comments).click();
    const fields = () => [...root.querySelectorAll('textarea[data-draft]')];
    type(fields()[0], 'Answer one');
    type(fields()[1], 'Answer two');
    fields()[1].setSelectionRange(3, 3);
    comments.set('c3', {text: 'Third', time: 3});
    assert.deepEqual(fields().map((one) => one.value), ['Answer one', 'Answer two', '']);
    assert.equal(document.activeElement.dataset.draft, 'c2');
    assert.equal(document.activeElement.selectionStart, 3);
});

test('a comment is text, also when it looks like markup', async() => {
    await open();
    const {root, session} = await show(stub);
    session.doc.getMap('comments').set('c1', {text: '<img src=x onerror=alert(1)> p<0.05', time: 1});
    named(root, texts.ui_panel_comments).click();
    assert.match(root.querySelector('.csp-thread').textContent, /<img src=x onerror=alert\(1\)> p<0\.05/);
    assert.equal(root.querySelector('.csp-thread img'), null);
});

test('the comment of a grader stays in the dialog until the server has it', async() => {
    await open();
    const {root} = await show(stub, {grades: true});
    named(root, texts.ui_panel_comments).click();
    named(root, texts.ui_feedback_new).click();
    type(root.querySelector('#csp-comment'), 'Which source? p<0.05');
    server.state = 'down';
    await confirm(root);
    assert.equal(root.querySelector('#csp-comment').value, 'Which source? p<0.05');
    assert.equal(root.querySelector('dialog [role=alert]').textContent, texts.ui_noconnection);
    server.state = 'ok';
    server.answers({[FEEDBACK]: {id: 12}});
    await confirm(root);
    assert.equal(root.querySelector('dialog'), null);
    assert.equal(root.querySelectorAll('.csp-thread-feedback').length, 1);
    assert.match(root.querySelector('.csp-thread-feedback').textContent, /Which source\? p<0\.05/);
});

test('the name of a version stays in the dialog until the server has it, and is saved once', async() => {
    await open();
    const {root} = await show(stub);
    named(root, texts.ui_panel_versions).click();
    named(root, texts.ui_version_new).click();
    type(root.querySelector('#csp-version'), 'Before A & B');
    server.state = 'refused';
    await confirm(root);
    assert.equal(root.querySelector('#csp-version').value, 'Before A & B');
    server.state = 'ok';
    server.answers({[ACTION]: {info: JSON.stringify(info())}});
    server.requests.length = 0;
    send(root.querySelector('dialog form'), 'submit');
    await confirm(root);
    assert.equal(server.named(ACTION).length, 1);
    assert.deepEqual([...root.querySelectorAll('.csp-versions strong')].map((one) => one.textContent), ['Before A & B']);
});

test('leaving is only questioned while something is not saved', async() => {
    await open();
    const {session} = await show(stub);
    const leave = () => !window.dispatchEvent(new Event('beforeunload', {cancelable: true}));
    assert.equal(leave(), false);
    server.state = 'down';
    session.doc.getText('text').insert(0, 'Unsaved');
    await session.round();
    assert.equal(leave(), true);
});
