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
 * Direct connections between the browsers in a workspace, for changes, cursors and voices without delay.
 *
 * The connections are set up by messages through Moodle. Where a network does not allow them, everything goes through Moodle.
 *
 * @module     mod_collabspace/rtc
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {REMOTE} from 'mod_collabspace/sync';

const MAXPEERS = 8;
const CHUNK = 60000;
const PATIENCE = 15000;

/** Connections of this page. */
export default class Mesh {
    /**
     * Constructor.
     *
     * @param {Session} session the workspace
     * @param {object} settings servers and voice
     */
    constructor(session, settings) {
        this.session = session;
        this.settings = settings;
        this.links = new Map();
        this.failed = new Map();
        this.track = null;
        this.listeners = [];
        session.on('peers', () => this.meet());
        session.on('message', message => this.receive(message));
        session.on('own', bytes => this.sendUpdate(bytes));
        session.on('cursor', state => this.sendState(state));
        window.addEventListener('pagehide', () => [...this.links.keys()].forEach(client => this.close(client)));
        this.meet();
    }

    /**
     * True if other roles have closed sections. Then the server has to check each change before anybody sees it.
     *
     * @return {boolean}
     */
    strict() {
        return this.session.info.roles.length > 0;
    }

    /**
     * Connects to new browsers and forgets those that are gone.
     */
    meet() {
        [...this.links.keys()].filter(client => !this.session.peers.has(client)).forEach(client => this.close(client));
        if (!this.session.info.edit && !this.session.config.facilitates) {
            // The server does not list people who only watch, so nobody could answer them.
            return;
        }
        this.session.peers.forEach((peer, client) => {
            // Of two browsers, the one with the lower id starts.
            const mine = this.session.client < client;
            if (mine && !this.links.has(client) && this.links.size < MAXPEERS && (this.failed.get(client) || 0) < 2) {
                this.start(client);
            }
        });
    }

    /**
     * Prepares a connection.
     *
     * @param {number} client id of the other browser
     * @return {object}
     */
    create(client) {
        const connection = new RTCPeerConnection({iceServers: this.settings.servers});
        const link = {connection, parts: new Map(), open: false};
        link.channel = connection.createDataChannel('csp', {negotiated: true, id: 1});
        link.channel.binaryType = 'arraybuffer';
        link.channel.onopen = () => this.opened(client, link);
        link.channel.onclose = () => this.close(client, link);
        link.channel.onmessage = event => this.incoming(client, link, event.data);
        link.timer = setTimeout(() => this.giveUp(client, link), PATIENCE);
        connection.onconnectionstatechange = () => {
            if (connection.connectionState === 'failed') {
                this.giveUp(client, link);
            }
        };
        connection.ontrack = event => {
            link.audio = link.audio || new Audio();
            link.audio.srcObject = new MediaStream([event.track]);
            link.audio.autoplay = true;
            link.audio.play().catch(() => null);
        };
        this.links.set(client, link);
        return link;
    }

    /**
     * Waits until the browser knows its addresses.
     *
     * @param {RTCPeerConnection} connection the connection
     * @return {Promise}
     */
    gathered(connection) {
        return new Promise(resolve => {
            const check = () => {
                if (connection.iceGatheringState === 'complete') {
                    resolve();
                }
            };
            connection.addEventListener('icegatheringstatechange', check);
            setTimeout(resolve, this.settings.servers.length ? 2500 : 1000);
            check();
        });
    }

    /**
     * Sends a message through Moodle.
     *
     * @param {number} client the receiver
     * @param {object} data the message
     */
    signal(client, data) {
        this.session.outbox.push({to: client, data: JSON.stringify(data)});
        this.session.wake(50, true);
    }

    /**
     * Offers a connection.
     *
     * @param {number} client id of the other browser
     */
    async start(client) {
        const link = this.create(client);
        try {
            if (this.settings.voice) {
                link.sender = link.connection.addTransceiver('audio', {direction: 'sendrecv'}).sender;
                link.sender.replaceTrack(this.track);
            }
            await link.connection.setLocalDescription();
            await this.gathered(link.connection);
            this.signal(client, {kind: 'offer', sdp: link.connection.localDescription.sdp});
        } catch (error) {
            this.giveUp(client, link);
        }
    }

    /**
     * Handles a message of another browser.
     *
     * @param {object} message client and data
     * @param {number} message.client id of the browser
     * @param {string} message.data offer, answer or address
     */
    async receive({client, data}) {
        let content;
        try {
            content = JSON.parse(data);
        } catch (error) {
            return;
        }
        if (typeof content?.sdp !== 'string') {
            return;
        }
        let link = this.links.get(client);
        try {
            if (content.kind === 'answer' && link && link.connection.signalingState === 'have-local-offer') {
                await link.connection.setRemoteDescription({type: 'answer', sdp: content.sdp});
            } else if (content.kind === 'offer' && client < this.session.client) {
                this.close(client);
                if (this.links.size >= MAXPEERS) {
                    return;
                }
                link = this.create(client);
                await link.connection.setRemoteDescription({type: 'offer', sdp: content.sdp});
                const transceiver = link.connection.getTransceivers()[0];
                if (transceiver && this.settings.voice) {
                    transceiver.direction = 'sendrecv';
                    link.sender = transceiver.sender;
                    link.sender.replaceTrack(this.track);
                }
                await link.connection.setLocalDescription();
                await this.gathered(link.connection);
                this.signal(client, {kind: 'answer', sdp: link.connection.localDescription.sdp});
            }
        } catch (error) {
            this.giveUp(client, link);
        }
    }

    /**
     * Ends an attempt that did not work.
     *
     * @param {number} client id of the other browser
     * @param {object} link the connection
     */
    giveUp(client, link) {
        if ((link && this.links.get(client) === link && !link.open) || link?.connection.connectionState === 'failed') {
            this.failed.set(client, (this.failed.get(client) || 0) + 1);
            this.close(client, link);
        }
    }

    /**
     * Closes a connection.
     *
     * @param {number} client id of the other browser
     * @param {object} [link] only this connection
     */
    close(client, link = this.links.get(client)) {
        if (!link || this.links.get(client) !== link) {
            return;
        }
        clearTimeout(link.timer);
        this.links.delete(client);
        this.session.live.delete(client);
        link.audio?.remove();
        link.connection.close();
        this.session.wake(200);
        this.tell();
    }

    /**
     * Begins with what the other one may be missing.
     *
     * @param {number} client id of the other browser
     * @param {object} link the connection
     */
    opened(client, link) {
        const {Y, doc, awareness} = this.session;
        clearTimeout(link.timer);
        link.open = true;
        this.failed.delete(client);
        this.session.live.add(client);
        link.channel.send(JSON.stringify({kind: 'state', state: awareness.getLocalState()}));
        if (this.session.pending.length && !this.strict()) {
            this.write(link, Y.mergeUpdates(this.session.pending));
        } else if (this.strict()) {
            link.channel.send('{"kind":"poke"}');
        }
        doc.emit('csp-live', []);
        this.tell();
    }

    /**
     * Sends bytes in parts that every browser accepts.
     *
     * @param {object} link the connection
     * @param {Uint8Array} bytes the bytes
     */
    write(link, bytes) {
        const id = Math.floor(Math.random() * 0xffffffff);
        const count = Math.ceil(bytes.length / CHUNK);
        for (let i = 0; i < count; i++) {
            const part = bytes.subarray(i * CHUNK, (i + 1) * CHUNK);
            const frame = new Uint8Array(8 + part.length);
            const view = new DataView(frame.buffer);
            view.setUint32(0, id);
            view.setUint16(4, i);
            view.setUint16(6, count);
            frame.set(part, 8);
            link.channel.send(frame);
        }
    }

    /**
     * Sends something to all connected browsers.
     *
     * @param {Function} work gets the connection
     */
    each(work) {
        this.links.forEach((link, client) => {
            try {
                if (link.open && link.channel.readyState === 'open') {
                    work(link, client);
                }
            } catch (error) {
                this.close(client, link);
            }
        });
    }

    /**
     * Sends an own change. After it was saved the server has it as well, so a lost one is no problem.
     *
     * @param {Uint8Array} bytes the change
     */
    sendUpdate(bytes) {
        if (this.strict()) {
            clearTimeout(this.poker);
            this.poker = setTimeout(async() => {
                await this.session.round();
                this.each(link => link.channel.send('{"kind":"poke"}'));
            }, 250);
            return;
        }
        this.each(link => this.write(link, bytes));
    }

    /**
     * Sends the own cursor, at most every 50 milliseconds.
     */
    sendState() {
        this.cursor =
            this.cursor ||
            setTimeout(() => {
                this.cursor = null;
                const text = JSON.stringify({kind: 'state', state: this.session.awareness.getLocalState()});
                this.each(link => link.channel.send(text));
            }, 50);
    }

    /**
     * Handles what arrives.
     *
     * @param {number} client id of the other browser
     * @param {object} link the connection
     * @param {string|ArrayBuffer} data text or part of a change
     */
    incoming(client, link, data) {
        if (typeof data === 'string') {
            let content;
            try {
                content = JSON.parse(data);
            } catch (error) {
                return;
            }
            if (content?.kind === 'state' && data.length < 30000) {
                this.session.setState(client, JSON.stringify(content.state));
            } else if (content?.kind === 'poke') {
                this.session.wake(30);
            }
            return;
        }
        if (data.byteLength < 8) {
            return;
        }
        const view = new DataView(data);
        const [id, place, count] = [view.getUint32(0), view.getUint16(4), view.getUint16(6)];
        const parts = link.parts.get(id) || [];
        parts[place] = new Uint8Array(data, 8);
        link.parts.set(id, parts);
        if (count > 200 || link.parts.size > 20) {
            this.close(client, link);
            return;
        }
        if (parts.filter(Boolean).length === count) {
            link.parts.delete(id);
            this.applyFrom(client, parts);
        }
    }

    /**
     * Applies a change of another browser, if it holds nothing but its own work.
     *
     * @param {number} client id of the other browser
     * @param {Uint8Array[]} parts the change
     */
    applyFrom(client, parts) {
        const {Y, doc, peers} = this.session;
        const bytes = new Uint8Array(parts.reduce((sum, part) => sum + part.length, 0));
        let place = 0;
        parts.forEach(part => {
            bytes.set(part, place);
            place += part.length;
        });
        if (!peers.get(client)?.edit || this.strict()) {
            return;
        }
        try {
            const {structs} = Y.decodeUpdate(bytes);
            if (structs.every(struct => struct.id.client === client)) {
                Y.applyUpdate(doc, bytes, REMOTE);
                this.session.active = Date.now();
            }
        } catch (error) {
            this.close(client);
        }
    }

    /**
     * Notes who wants to know about new connections.
     *
     * @param {Function} listener called after each change
     */
    onChange(listener) {
        this.listeners.push(listener);
    }

    /**
     * Tells about new or lost connections.
     */
    tell() {
        this.listeners.forEach(listener => listener());
    }

    /**
     * Switches the own microphone on or off. The permission is asked for with the first use.
     *
     * @param {boolean} on true while the person speaks
     * @return {Promise<boolean>} false if there is no microphone or no permission
     */
    async talk(on) {
        this.wanted = on;
        if (on && !this.track) {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    audio: {echoCancellation: true, noiseSuppression: true}
                });
                this.track = stream.getAudioTracks()[0];
                await Promise.all([...this.links.values()].map(link => link.sender?.replaceTrack(this.track)));
            } catch (error) {
                return false;
            }
        }
        if (this.track) {
            // The button may have been released while the browser was asking.
            this.track.enabled = this.wanted;
        }
        clearTimeout(this.silence);
        if (!this.wanted) {
            // The sign of the browser that the microphone is in use should not stay on for ever.
            this.silence = setTimeout(() => {
                this.track?.stop();
                this.track = null;
                this.links.forEach(link => link.sender?.replaceTrack(null));
            }, 20000);
        }
        this.session.awareness.setLocalStateField('talking', this.wanted);
        return true;
    }
}
