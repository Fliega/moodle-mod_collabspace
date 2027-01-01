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
 * Keeps the document of a workspace the same for everybody.
 *
 * All changes go through Moodle, which checks and stores them. Direct connections between browsers only make it faster.
 *
 * @module     mod_collabspace/sync
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call, COLOURS, fromBase64, toBase64} from 'mod_collabspace/lib';
import Store from 'mod_collabspace/store';

/** Origin of changes that did not happen on this page. */
export const REMOTE = 'csp-remote';

/** Connection of one page to a workspace. */
export default class Session {
    /**
     * Constructor.
     *
     * @param {object} config values of the page
     * @param {object} core the library with Yjs
     */
    constructor(config, core) {
        const {Y, awareness} = core;
        this.Y = Y;
        this.config = config;
        this.doc = new Y.Doc();
        this.client = this.doc.clientID;
        this.awareness = new awareness.Awareness(this.doc);
        this.store = new Store(M.cfg.wwwroot, config.user, config.room, this.client);
        this.listeners = {};
        this.info = this.limit(config.info);
        this.people = new Map(config.people.map(person => [person.id, person]));
        this.owners = new Map();
        this.peers = new Map();
        this.live = new Set();
        this.pending = [];
        this.pastes = [];
        this.outbox = [];
        this.seen = new Map();
        this.gaps = new Map();
        this.seq = 0;
        this.card = 0;
        this.saved = 0;
        this.tries = 0;
        this.failures = 0;
        // Milliseconds the server needed for the last answer.
        this.took = 0;
        this.active = 0;
        this.state = 'loading';
        this.timer = null;
        this.running = null;
        this.closed = false;
        this.awareness.setLocalState({user: this.look(config.user)});
        this.doc.on('update', (bytes, origin, doc, transaction) => this.changed(bytes, transaction));
    }

    /**
     * Adds a listener.
     *
     * @param {string} name status, peers, people, info, cards or message
     * @param {Function} listener gets the news
     */
    on(name, listener) {
        (this.listeners[name] = this.listeners[name] || []).push(listener);
    }

    /**
     * Tells the listeners.
     *
     * @param {string} name kind of news
     * @param {*} data the news
     */
    emit(name, data) {
        (this.listeners[name] || []).forEach(listener => listener(data));
    }

    /**
     * Name and colour for a cursor.
     *
     * @param {number} userid the person
     * @return {object}
     */
    look(userid) {
        const person = this.people.get(userid);
        const color = COLOURS[person ? person.colour : 9];
        return {name: person ? person.name : '', color, colorLight: color + '33', id: userid};
    }

    /**
     * Person who has written something.
     *
     * @param {number} client client id of the change
     * @return {object|null}
     */
    author(client) {
        const userid = client === this.client ? this.config.user : this.owners.get(client) || this.peers.get(client)?.user;
        return this.people.get(userid) || null;
    }

    /**
     * Name of a person, also of somebody who has not been here yet.
     *
     * @param {number} id the person
     * @return {string}
     */
    nameOf(id) {
        return this.people.get(id)?.name || this.config.members.find(person => person.id === id)?.name || '';
    }

    /**
     * People who can be mentioned.
     *
     * @return {Array}
     */
    mentionable() {
        return this.config.members.filter(person => person.id !== this.config.user);
    }

    /**
     * Loads the workspace and starts the regular exchange.
     *
     * @return {Promise} done once the document is complete
     */
    async start() {
        const left = await this.store.left();
        do {
            // Everything has to be there before somebody may write.
            await this.round();
            if (this.failures) {
                throw new Error(this.state);
            }
        } while (this.more);
        if (this.config.info.edit) {
            await this.recover(left);
        }
        document.addEventListener('visibilitychange', () => this.wake(document.hidden ? 2000 : 0));
        // Two windows side by side: this one was never hidden while somebody logged in again in the other one.
        window.addEventListener('focus', () => this.state === 'ended' && this.wake(0));
        window.addEventListener('online', () => this.wake(0));
        window.addEventListener('pagehide', () => this.leave());
        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                this.closed = false;
                this.wake(0);
            }
        });
        this.awareness.on('update', (change, origin) => {
            if (origin === 'local') {
                this.emit('cursor', this.awareness.getLocalState());
            }
        });
        this.plan();
    }

    /**
     * Saves changes that an earlier page could not save.
     *
     * @param {Array} left key and bytes of each
     */
    async recover(left) {
        for (const {key, bytes} of left) {
            try {
                const answer = await this.send({update: toBase64(bytes)});
                if (answer.status === 'missing') {
                    continue;
                }
                await this.store.forget(key);
                this.recovered = this.recovered || answer.status === 'saved';
                this.lost = this.lost || answer.status === 'refused';
                this.take(answer);
            } catch (error) {
                if (error.kind === 'refused') {
                    this.lost = true;
                    await this.store.forget(key);
                }
            }
        }
    }

    /**
     * Notes a change of the document.
     *
     * @param {Uint8Array} bytes the change
     * @param {object} transaction where it comes from
     */
    changed(bytes, transaction) {
        if (!transaction.local || transaction.origin === REMOTE) {
            return;
        }
        this.pending.push(bytes);
        this.active = Date.now();
        this.emit('own', bytes);
        if (this.state !== 'offline' && this.state !== 'ended' && this.state !== 'refused') {
            this.show('saving');
            this.wake(this.live.size ? 1200 : 450, true);
        }
        clearTimeout(this.keeper);
        this.keeper = setTimeout(() => this.keep(), 300);
    }

    /**
     * Keeps the unsaved changes in the browser.
     */
    keep() {
        const all = (this.sending || []).concat(this.pending);
        if (all.length) {
            this.store.keep(this.Y.mergeUpdates(all));
        }
    }

    /**
     * True if something is not on the server yet.
     *
     * @return {boolean}
     */
    unsaved() {
        return this.pending.length > 0 || Boolean(this.sending);
    }

    /**
     * Changes the shown state.
     *
     * @param {string} state loading, saved, saving, offline, ended or refused
     */
    show(state) {
        if (state !== this.state) {
            this.state = state;
            this.emit('status', state);
        }
    }

    /**
     * Next exchange after some time, or earlier if one is planned already.
     *
     * @param {number} wait milliseconds
     * @param {boolean} steady true to leave a planned earlier time alone
     */
    wake(wait, steady = false) {
        const time = Date.now() + wait;
        if (this.closed || (steady && this.timer && this.planned <= time)) {
            return;
        }
        clearTimeout(this.timer);
        this.planned = time;
        this.timer = setTimeout(() => {
            this.timer = null;
            if (document.hidden && this.state === 'ended') {
                return;
            }
            this.retry().catch(error => window.console.error(error));
        }, wait);
    }

    /**
     * Exchanges now and plans the next exchange.
     */
    async retry() {
        await this.round();
        this.plan();
    }

    /**
     * Time until the next exchange, depending on what happens.
     */
    plan() {
        // In a full lecture everybody asks less often, and a slow server gets three times the pause that it needs for an answer.
        const base = Math.max(this.config.interval * Math.max(1, this.peers.size / 12), Math.min(20000, this.took * 3));
        if (this.state === 'refused' || this.state === 'ended') {
            // Somebody logs in again in another tab or window. A request from here would start a session of its own, and the login
            // there would be refused. The page goes on when somebody comes back to it.
            return;
        }
        if (this.failures) {
            this.wake(Math.min(30000, 1500 * 2 ** this.failures) * (0.75 + Math.random() / 2), true);
        } else if (this.more || this.outbox.length) {
            this.wake(50, true);
        } else if (this.pending.length) {
            this.wake(Math.max(this.tries ? 1500 : 450, Math.min(5000, this.took)), true);
        } else if (document.hidden) {
            this.wake(12000, true);
        } else if (this.config.embed || !this.peers.size) {
            this.wake(base * 2, true);
        } else if ([...this.peers.keys()].every(client => this.live.has(client))) {
            this.wake(base * 2.5, true);
        } else {
            // While somebody works, the others should not wait long.
            this.wake(Date.now() - this.active < 10000 ? Math.max(900, this.took * 3, base * 0.6) : base, true);
        }
    }

    /**
     * One exchange with the server. Only one runs at a time.
     *
     * @return {Promise}
     */
    round() {
        this.running =
            this.running ||
            this.exchange().finally(() => {
                this.running = null;
            });
        return this.running;
    }

    /**
     * What has to be sent.
     *
     * @return {Uint8Array|null}
     */
    bundle() {
        if (!this.pending.length) {
            return null;
        }
        if (this.tries < 3) {
            return this.Y.mergeUpdates(this.pending);
        }
        // Somebody has left before the server had the changes that ours build on. We hand them in as well.
        const clocks = this.Y.decodeStateVector(this.Y.encodeStateVector(this.doc));
        clocks.set(this.client, this.saved);
        this.gaps.forEach((clock, client) => clocks.set(client, clock));
        return this.Y.encodeStateAsUpdate(this.doc, this.Y.encodeStateVector(clocks));
    }

    /**
     * Sends and receives once.
     */
    async exchange() {
        const update = this.bundle();
        const relay = this.tries >= 3;
        const clock = this.Y.getState(this.doc.store, this.client);
        const pastes = this.pastes.splice(0);
        const messages = this.outbox.splice(0, 20);
        this.sending = this.pending.splice(0);
        if (!this.sending.length) {
            this.sending = null;
        }
        const back = () => {
            this.pending = (this.sending || []).concat(this.pending);
            this.pastes = pastes.concat(this.pastes);
            this.sending = null;
        };
        let answer;
        const start = Date.now();
        try {
            answer = await this.send({update: update ? toBase64(update) : '', relay, pastes, messages});
        } catch (error) {
            back();
            this.outbox = messages.concat(this.outbox);
            this.failed(error);
            return;
        }
        this.failures = 0;
        this.took = Date.now() - start;
        if (answer.status === 'missing') {
            back();
            this.tries++;
            answer.missing.forEach(gap => this.gaps.set(gap.client, gap.clock));
        } else if (answer.status === 'refused') {
            back();
            this.show('refused');
        } else {
            this.sending = null;
            if (answer.status === 'saved') {
                this.saved = clock;
                this.tries = 0;
                this.gaps.clear();
                if (!this.pending.length) {
                    this.store.forget();
                }
            }
        }
        this.take(answer);
        if (this.state !== 'refused') {
            this.show(this.pending.length ? 'saving' : 'saved');
        }
    }

    /**
     * Handles a request that did not work.
     *
     * @param {Error} error what happened
     */
    failed(error) {
        this.failures++;
        if (error.kind === 'ended') {
            this.show('ended');
        } else if (error.kind === 'refused') {
            // For example a change that is too large, or a workspace that was deleted in the meantime.
            this.reason = error.message;
            this.show('refused');
        } else {
            this.show('offline');
        }
    }

    /**
     * Calls the web service.
     *
     * @param {object} values what is not empty
     * @param {object} options as for call
     * @return {Promise<object>}
     */
    send(values, options) {
        const {user, ...state} = this.awareness.getLocalState() || {};
        return call(
            'mod_collabspace_sync',
            {
                roomid: this.config.room,
                client: this.client,
                seq: this.seq,
                owners: this.owners.size,
                card: this.card,
                state: user ? JSON.stringify(state) : '',
                ...values
            },
            options
        );
    }

    /**
     * Takes over an answer of the server.
     *
     * @param {object} answer the answer
     */
    take(answer) {
        answer.people.forEach(person => this.people.set(person.id, person));
        if (answer.owners.length) {
            this.owners = new Map(answer.owners.map(row => [row.client, row.user]));
            this.emit('people');
        }
        if (answer.steps.length) {
            const before = this.Y.encodeStateVector(this.doc).join();
            this.apply(() => answer.steps.forEach(step => this.Y.applyUpdate(this.doc, fromBase64(step), REMOTE)));
            if (before !== this.Y.encodeStateVector(this.doc).join()) {
                this.active = Date.now();
            }
        }
        this.seq = answer.seq;
        this.more = answer.more;
        this.meet(answer.peers);
        if (answer.cards.length) {
            this.card = answer.cards[answer.cards.length - 1].id;
            this.emit('cards', answer.cards);
        }
        if (answer.info !== this.known) {
            this.known = answer.info;
            this.info = this.limit(JSON.parse(answer.info));
            this.emit('info', this.info);
        }
    }

    /**
     * Inside of another page the workspace is only shown: a grader should not change it by accident.
     *
     * @param {object} info state of the workspace
     * @returns {object} the same
     */
    limit(info) {
        info.edit = info.edit && !this.config.embed;
        return info;
    }

    /**
     * Applies changes of others in one go, so that the page is drawn once.
     *
     * @param {Function} work applies them
     */
    apply(work) {
        this.Y.transact(this.doc, work, REMOTE, false);
    }

    /**
     * Compares the list of browsers in the workspace.
     *
     * @param {Array} list what the server says
     */
    meet(list) {
        const present = new Set(list.map(peer => peer.client));
        let changed = false;
        [...this.peers.keys()]
            .filter(client => !present.has(client))
            .forEach(client => {
                this.peers.delete(client);
                this.setState(client, null);
                changed = true;
            });
        list.forEach(peer => {
            changed = changed || !this.peers.has(peer.client);
            this.peers.set(peer.client, {user: peer.user, edit: peer.edit, teacher: peer.teacher});
            if (!this.live.has(peer.client)) {
                this.setState(peer.client, peer.state);
            }
            peer.messages.forEach(message => {
                if (message.number > (this.seen.get(peer.client) || 0)) {
                    this.seen.set(peer.client, message.number);
                    this.emit('message', {client: peer.client, data: message.data});
                }
            });
        });
        if (changed) {
            this.active = Date.now();
            this.emit('peers');
        }
    }

    /**
     * Takes over cursor and other passing state of another browser. Name and colour always come from the server.
     *
     * @param {number} client id of the browser
     * @param {string|null} text the state as JSON, null if it is gone
     */
    setState(client, text) {
        const {states, meta} = this.awareness;
        const known = states.has(client);
        let state = null;
        try {
            state = text ? JSON.parse(text) : null;
        } catch (error) {
            state = null;
        }
        const peer = this.peers.get(client);
        if (!state || typeof state !== 'object' || !peer) {
            if (known) {
                states.delete(client);
                this.awareness.emit('change', [{added: [], updated: [], removed: [client]}, REMOTE]);
                this.awareness.emit('update', [{added: [], updated: [], removed: [client]}, REMOTE]);
            }
            return;
        }
        state.user = this.look(peer.user);
        const same = known && JSON.stringify(states.get(client)) === JSON.stringify(state);
        meta.set(client, {clock: (meta.get(client)?.clock || 0) + 1, lastUpdated: Date.now()});
        if (!same) {
            states.set(client, state);
            const change = {added: known ? [] : [client], updated: known ? [client] : [], removed: []};
            this.awareness.emit('change', [change, REMOTE]);
            this.awareness.emit('update', [change, REMOTE]);
        }
    }

    /**
     * Notes a large insertion.
     *
     * @param {number} chars its length
     * @param {boolean} inside true if it was copied in this workspace
     */
    pasted(chars, inside) {
        if (chars >= 250) {
            this.pastes.push({chars, inside});
        }
    }

    /**
     * Last request of a page.
     */
    leave() {
        if (this.closed) {
            return;
        }
        this.keep();
        const all = (this.sending || []).concat(this.pending);
        const update = all.length && this.tries < 3 ? toBase64(this.Y.mergeUpdates(all)) : '';
        this.closed = true;
        clearTimeout(this.timer);
        this.timer = null;
        // A browser sends at most 64 KB at this moment. Larger changes wait in the browser for the next visit.
        this.send({update: update.length < 60000 ? update : '', leave: true, state: ''}, {keepalive: true})
            .then(answer => {
                return answer.status === 'saved' ? this.store.forget() : null;
            })
            .catch(() => null);
    }
}
