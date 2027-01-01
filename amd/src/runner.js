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
 * Runs code of students in a frame of its own origin, without network and without access to the page.
 *
 * @module     mod_collabspace/runner
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {h, request, t} from 'mod_collabspace/lib';

const FILES = {
    'pyodide.asm.mjs': ['pyodide.asm.js', 'text'],
    'pyodide.asm.wasm': ['pyodide.asm.wasm', 'arrayBuffer'],
    'python_stdlib.zip': ['python_stdlib.zip', 'arrayBuffer'],
    'pyodide-lock.json': ['pyodide-lock.json', 'text']
};
const LIMIT = 30000;
/** @type {number} Milliseconds to load a file. Python has 12 MB. */
const LOADING = 180000;
const files = {};

/**
 * Loads a file once.
 *
 * @param {string} address where it is
 * @param {string} kind text or arrayBuffer
 * @return {Promise}
 */
const fetchFile = (address, kind) => {
    files[address] =
        files[address] ||
        request(
            address,
            {},
            response => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                return response[kind]();
            },
            LOADING
        ).catch(() => {
            delete files[address];
            throw new Error(t('loadfailed'));
        });
    return files[address];
};

// The frame only passes messages on. The worker in it cannot freeze the page and can be ended at any time.
const PAGE =
    `<!DOCTYPE html><meta http-equiv="Content-Security-Policy" content="default-src 'none';
script-src 'unsafe-inline' 'unsafe-eval' 'wasm-unsafe-eval' blob:; worker-src blob:; connect-src blob:"><script>
let worker = null;
addEventListener('message', event => {
    if (event.source !== parent) { return; }
    if (event.data.code) {
        worker = new Worker(URL.createObjectURL(new Blob([event.data.code], {type: 'text/javascript'})));
        worker.onmessage = message => parent.postMessage(message.data, '*');
        worker.onerror = error => parent.postMessage({type: 'broken', text: String(error.message || '')}, '*');
        parent.postMessage({type: 'loaded'}, '*');
    } else if (worker) { worker.postMessage(event.data.job); }
});
parent.postMessage({type: 'frame'}, '*');
</` + 'script>';

/** Runs one program after the other. */
export default class Runner {
    /**
     * Constructor.
     *
     * @param {object} config values of the page
     * @param {Function} listener gets the messages: loading, ready, output, tests, done
     */
    constructor(config, listener) {
        this.config = config;
        this.listener = listener;
        this.frame = null;
        this.receive = event => {
            if (this.frame && event.source === this.frame.contentWindow && event.data && typeof event.data.type === 'string') {
                this.handle(event.data);
            }
        };
        window.addEventListener('message', this.receive);
    }

    /**
     * Handles a message of the frame.
     *
     * @param {object} message type and values
     */
    handle(message) {
        if (message.type === 'frame' || message.type === 'loaded') {
            this.next?.(message.type);
            return;
        }
        if (message.type === 'broken') {
            this.stop();
            this.listener({type: 'output', stream: 'err', text: String(message.text)});
            this.listener({type: 'done', ok: false, ms: 0});
            return;
        }
        if (message.type === 'ready') {
            this.warm = true;
            this.limit();
        }
        if (message.type === 'done') {
            clearTimeout(this.timer);
            this.busy = false;
            if (this.used) {
                // Timers of the program may still print something, but not for ever.
                this.timer = setTimeout(() => this.stop(), LIMIT);
            }
        }
        this.listener(message);
    }

    /**
     * Ends a program that does not end by itself.
     */
    limit() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            this.stop();
            this.listener({type: 'output', stream: 'err', text: t('run_limit', LIMIT / 1000)});
            this.listener({type: 'done', ok: false, ms: LIMIT});
        }, LIMIT);
    }

    /**
     * Prepares the frame.
     *
     * @return {Promise}
     */
    async open() {
        const code = await fetchFile(`${this.config.lib}runner.js?v=${this.config.version}`, 'text');
        const wait = kind =>
            new Promise(resolve => {
                this.next = type => type === kind && resolve();
            });
        const frame = wait('frame');
        this.frame = h('iframe', {sandbox: 'allow-scripts', srcdoc: PAGE, hidden: true, title: t('run')});
        document.body.append(this.frame);
        await frame;
        const loaded = wait('loaded');
        this.frame.contentWindow.postMessage({code}, '*');
        await loaded;
    }

    /**
     * Runs a program.
     *
     * @param {object} job language, files, main, input and tests
     */
    async run(job) {
        if (this.used) {
            // Timers of an earlier JavaScript program would print into the output of this one.
            this.stop();
        }
        this.busy = true;
        const token = (this.token = {});
        try {
            this.listener({type: 'loading', first: job.language === 'python' && !this.warm});
            const runtime = {};
            if (job.language === 'python' && !this.warm) {
                await Promise.all(
                    Object.entries(FILES).map(async([name, [file, kind]]) => {
                        runtime[name] = await fetchFile(`${this.config.lib}pyodide/${file}?v=${this.config.version}`, kind);
                    })
                );
            }
            if (!this.frame) {
                await this.open();
            }
            if (this.token !== token) {
                return;
            }
            this.used = job.language !== 'python';
            this.frame.contentWindow.postMessage({job: {...job, runtime}}, '*');
            if (job.language !== 'python' || this.warm) {
                this.limit();
            }
        } catch (error) {
            this.stop();
            this.listener({type: 'output', stream: 'err', text: error.message});
            this.listener({type: 'done', ok: false, ms: 0});
        }
    }

    /**
     * Stops the program at once.
     */
    stop() {
        clearTimeout(this.timer);
        this.token = null;
        this.frame?.remove();
        this.frame = null;
        this.warm = false;
        this.used = false;
        this.busy = false;
    }
}
