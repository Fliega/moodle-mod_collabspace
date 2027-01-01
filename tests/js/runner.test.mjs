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
 * The code lab: programs run in a closed frame, end in time and do not disturb the next one.
 *
 * @module     mod_collabspace/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, server, settle, texts} from './kit/moodle.mjs';
import {config, open} from './site.mjs';

/** Starts a runner. The frame of the test only notes what it gets. */
const begin = async(answers = {}) => {
    await open();
    mock.timers.enable({apis: ['setTimeout']});
    server.answers({'runner.js': 'worker', 'pyodide/': 'file', ...answers});
    const news = [];
    const {default: Runner} = await load('runner');
    const runner = new Runner(config(), (message) => news.push(message));
    const jobs = [];
    const frames = () => [...document.querySelectorAll('iframe')];
    const tell = (data, frame = frames().at(-1)) => window.dispatchEvent(Object.assign(new Event('message'), {data, source: frame.contentWindow}));
    const run = async(language) => {
        const done = runner.run({language, files: {}, main: 'main', input: '', tests: false});
        await settle();
        const frame = frames().at(-1);
        if (frame && !frame.isopen) {
            frame.isopen = true;
            Object.defineProperty(frame, 'contentWindow', {configurable: true, value: {postMessage: (message) => message.job && jobs.push(message.job)}});
            tell({type: 'frame'});
            await settle();
            tell({type: 'loaded'});
        }
        await done;
    };
    return {runner, news, jobs, frames, tell, run};
};

afterEach(() => mock.timers.reset());

test('the frame has no access to the site and to the network', async() => {
    const {frames, run} = await begin();
    await run('javascript');
    assert.equal(frames()[0].getAttribute('sandbox'), 'allow-scripts');
    assert.match(frames()[0].getAttribute('srcdoc'), /default-src 'none'/);
    assert.doesNotMatch(frames()[0].getAttribute('srcdoc'), /connect-src [^"]*(https?:|\*)/);
});

test('an endless loop is ended after 30 seconds', async() => {
    const {runner, news, frames, run} = await begin();
    await run('javascript');
    mock.timers.tick(30000);
    assert.deepEqual(news.slice(-2), [{type: 'output', stream: 'err', text: texts.ui_run_limit.replace('{$a}', 30)}, {type: 'done', ok: false, ms: 30000}]);
    assert.equal(frames().length, 0);
    assert.equal(runner.busy, false);
});

test('a JavaScript program with a timer does not print into the next one', async() => {
    const {frames, tell, run, jobs} = await begin();
    await run('javascript');
    const first = frames()[0];
    tell({type: 'done', ok: true, ms: 1});
    await run('javascript');
    assert.equal(first.isConnected, false);
    assert.equal(frames().length, 1);
    assert.equal(jobs.length, 2);
});

test('a program that says it is done and goes on is ended quietly', async() => {
    const {news, frames, tell, run} = await begin();
    await run('javascript');
    tell({type: 'done', ok: true, ms: 1});
    const before = news.length;
    mock.timers.tick(30000);
    assert.equal(frames().length, 0);
    assert.equal(news.length, before);
});

test('Python stays loaded for the next program', async() => {
    const {frames, tell, run, jobs} = await begin();
    await run('python');
    tell({type: 'ready'});
    tell({type: 'done', ok: true, ms: 1});
    const first = frames()[0];
    mock.timers.tick(60000);
    await run('python');
    assert.equal(frames()[0] === first, true);
    assert.deepEqual(jobs.map((job) => Object.keys(job.runtime).length), [4, 0]);
    assert.equal(server.named('pyodide/').length, 4);
});

test('messages of other windows are ignored', async() => {
    const {news, run} = await begin();
    await run('javascript');
    const before = news.length;
    window.dispatchEvent(Object.assign(new Event('message'), {data: {type: 'done', ok: true}, source: window}));
    assert.equal(news.length, before);
});

for (const state of ['refused', 'down', 'hanging']) {
    test(`server ${state}: the button works again, and the next try loads the files anew`, async() => {
        const {runner, news, run, jobs} = await begin();
        server.state = state;
        const failed = runner.run({language: 'python', files: {}, main: 'main'});
        await settle();
        mock.timers.tick(180000);
        await failed;
        assert.deepEqual(news.slice(-2).map((one) => one.text ?? one.ok), [texts.ui_loadfailed, false]);
        assert.equal(runner.busy, false);
        server.state = 'ok';
        await run('python');
        assert.equal(jobs.length, 1);
    });
}
