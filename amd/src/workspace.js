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
 * Page of a workspace: frame around the editor, state of the connection, people and actions.
 *
 * @module     mod_collabspace/workspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    attempt,
    avatar,
    button,
    call,
    dialog,
    h,
    icon,
    load,
    menu,
    readConfig,
    t,
    toast
} from 'mod_collabspace/lib';
import Pending from 'core/pending';
import * as laser from 'mod_collabspace/laser';
import Mesh from 'mod_collabspace/rtc';
import Panels from 'mod_collabspace/panels';
import Session from 'mod_collabspace/sync';

const STATES = {loading: 'history', saved: 'check', saving: 'history', offline: 'flag', ended: 'flag', refused: 'flag'};

/** The page. */
class Workspace {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root element of the workspace
     * @param {object} config values of the page
     * @param {object} core library with Yjs
     */
    constructor(root, config, core) {
        this.root = root;
        this.config = config;
        this.session = new Session(config, core);
        this.following = null;
        this.mode = null;
    }

    /**
     * Loads the content and shows the editor.
     */
    async start() {
        const {config, session, root} = this;
        const source = {doc: 'mod_collabspace/mode_doc', board: 'mod_collabspace/mode_board', code: 'mod_collabspace/mode_code'}[
            config.mode
        ];
        const [module] = await Promise.all([import(source), session.start()]);
        this.frame();
        root.querySelector('[data-region="loading"]').remove();
        this.mode = await module.create({
            host: this.host,
            toolbar: this.toolbar,
            session,
            config,
            root,
            onMark: id => this.panels.show(id)
        });
        this.panels.changed();
        if (!config.embed && !this.mode.ownLaser) {
            this.addLaser();
        }
        session.on('status', () => this.drawStatus());
        session.on('peers', () => this.drawPeople());
        session.on('people', () => this.mode.refresh());
        session.on('info', info => this.update(info));
        session.on('mention', userid =>
            call('mod_collabspace_room_action', {roomid: config.room, action: 'mention', number: userid}).catch(() => null)
        );
        session.awareness.on('change', () => this.follow());
        if (config.rtc && window.RTCPeerConnection) {
            this.mesh = new Mesh(session, config.rtc);
            this.mesh.onChange(() => this.drawPeople());
        }
        setInterval(() => this.present(), 700);
        this.phase = session.info.phase;
        this.edit = session.info.edit;
        this.drawStatus();
        this.drawPeople();
        this.drawBanners();
        if (session.recovered) {
            toast(t('recovered'), 'success');
        }
        if (session.lost) {
            toast(t('recover_refused'), 'warning');
        }
        window.addEventListener('beforeunload', event => {
            if (session.unsaved() && ['offline', 'ended', 'refused'].includes(session.state)) {
                event.preventDefault();
            }
        });
    }

    /**
     * Builds the frame.
     */
    frame() {
        const {config, session, root} = this;
        this.status = h('span.csp-status', {role: 'status'});
        this.people = h('div.csp-stack');
        this.banners = h('div.csp-banners', {'aria-live': 'polite'});
        this.toolbar = h('div.csp-toolbar', {'role': 'toolbar', 'aria-label': t('tools')});
        this.host = h('div.csp-host');
        const panel = h('aside.csp-panel', {'hidden': true, 'aria-label': t('panel')});
        const rail = h('div.csp-rail');
        const sign = {doc: 'doc', board: 'board', code: 'code'}[config.mode];
        this.focusButton = button('focus', t('focus'), () => this.focus());
        this.actions = h('div.csp-actions', {}, this.people);
        if (config.rtc?.voice && window.RTCPeerConnection && navigator.mediaDevices) {
            this.actions.append(this.voiceButton());
        }
        if (config.spotlights && !config.embed) {
            this.spotButton = button('screen', t('spotlight'), () => this.spotlight(!session.info.shown), {
                'text': true,
                'aria-pressed': 'false'
            });
            this.actions.append(this.spotButton);
        }
        this.actions.append(
            h(
                'span.csp-anchor',
                {},
                button('more', t('more'), event => menu(event.currentTarget, this.menuItems()), {
                    'aria-haspopup': 'menu',
                    'aria-expanded': 'false'
                })
            )
        );
        if (!config.embed) {
            this.actions.append(this.focusButton);
        }
        root.append(
            h(
                'header.csp-top',
                {},
                h('span.csp-sign', {}, icon(sign)),
                h('div.csp-title', {}, h('strong', {}, config.name), this.status),
                this.actions
            ),
            this.banners,
            h('div.csp-body', {}, h('div.csp-main', {}, this.toolbar, this.host), panel, rail)
        );
        this.toolbar.hidden = !session.info.edit && config.mode === 'doc';
        this.panels = new Panels({
            host: panel,
            rail,
            session,
            config,
            root,
            mode: () => this.mode,
            onFollow: client => this.setFollowing(client)
        });
        root.addEventListener('keydown', event => {
            if (
                event.key === 'Escape' &&
                root.classList.contains('csp-focus') &&
                !event.defaultPrevented &&
                !root.querySelector('dialog')
            ) {
                this.focus();
            }
        });
    }

    /**
     * Entries of the menu.
     *
     * @return {Array}
     */
    menuItems() {
        const {config, session} = this;
        const formats = {docx: 'doc', md: 'doc', png: 'image', svg: 'image', file: 'code'};
        const items = [
            {
                icon: 'authors',
                label: t('authors'),
                checked: Boolean(this.authors),
                run: () => {
                    this.authors = !this.authors;
                    this.root.classList.toggle('csp-authors', this.authors);
                    this.mode.authors(this.authors);
                }
            }
        ];
        if (config.owner) {
            items.push(
                null,
                ...Object.keys(this.mode.formats).map(name => ({
                    icon: formats[name],
                    label: t('save_' + name),
                    run: this.mode.formats[name]
                }))
            );
            ['pdf', 'html']
                .filter(name => config.links[name])
                .forEach(name =>
                    items.push({
                        icon: 'doc',
                        label: t('save_' + name),
                        run: async() => {
                            if (await this.save()) {
                                window.location.assign(config.links[name]);
                            } else {
                                toast(t('handin_unsaved'), 'warning');
                            }
                        }
                    })
                );
        }
        if (config.links.replay && !config.embed) {
            items.push(null, {icon: 'play', label: t('replay_open'), href: config.links.replay});
        }
        if (config.handin && session.info.edit && !config.template) {
            items.push(null, {icon: 'send', label: t('handin'), run: () => this.handIn()});
        }
        return items;
    }

    /**
     * Button for the microphone: speaks as long as it is held, by mouse, finger or space bar.
     *
     * @return {HTMLElement}
     */
    voiceButton() {
        const talk = async on => {
            if (this.talking === on) {
                return;
            }
            this.talking = on;
            element.setAttribute('aria-pressed', String(on));
            if (!(await this.mesh?.talk(on)) && on) {
                this.talking = false;
                element.setAttribute('aria-pressed', 'false');
                toast(t('voice_refused'), 'warning');
            }
        };
        const element = button('mic', t('voice'), () => null, {
            'text': true,
            'aria-pressed': 'false',
            'pointerdown': event => {
                element.setPointerCapture(event.pointerId);
                talk(true);
            },
            'pointerup': () => talk(false),
            'pointercancel': () => talk(false),
            'blur': () => talk(false),
            'contextmenu': event => event.preventDefault(),
            'keydown': event => {
                if (event.key === ' ' || event.key === 'Enter') {
                    event.preventDefault();
                    talk(true);
                }
            },
            'keyup': () => talk(false)
        });
        this.voice = element;
        element.hidden = true;
        return element;
    }

    /**
     * Adds the pointer for texts and code.
     */
    addLaser() {
        const point = laser.start(this.host, this.mode, this.session);
        const element = button(
            'laser',
            t('laser'),
            () => {
                const on = element.getAttribute('aria-pressed') !== 'true';
                element.setAttribute('aria-pressed', String(on));
                point(on);
            },
            {'aria-pressed': 'false'}
        );
        this.toolbar.append(h('div.csp-tools.csp-tools-end', {}, element));
    }

    /**
     * Shows whether everything is saved.
     */
    drawStatus() {
        const {state} = this.session;
        this.status.className = 'csp-status csp-status-' + state;
        const text = state === 'saved' && !this.session.info.edit ? t('readonly') : t('state_' + state);
        this.status.replaceChildren(icon(state === 'saved' && !this.session.info.edit ? 'eye' : STATES[state]), text);
        if (state !== this.state) {
            this.state = state;
            this.drawBanners();
        }
    }

    /**
     * Shows who is here.
     */
    drawPeople() {
        const {session} = this;
        const seen = new Set([this.config.user]);
        const faces = [];
        session.peers.forEach((peer, client) => {
            const person = session.people.get(peer.user);
            if (!person || seen.has(peer.user)) {
                return;
            }
            seen.add(peer.user);
            const state = session.awareness.getStates().get(client);
            const face = avatar(person, 'button', {
                'type': 'button',
                'title': t('follow', person.name),
                'aria-pressed': String(this.following === client),
                'click': () => this.setFollowing(this.following === client ? null : client)
            });
            face.classList.toggle('csp-talking', Boolean(state?.talking));
            face.classList.toggle('csp-live', session.live.has(client));
            faces.push(face);
        });
        this.people.replaceChildren(
            ...faces.slice(0, 6),
            faces.length > 6 ? h('span.csp-avatar.csp-c9', {}, '+' + (faces.length - 6)) : ''
        );
        if (this.voice) {
            this.voice.hidden = !session.live.size;
        }
    }

    /**
     * Says why changes are not saved at the moment.
     *
     * @param {Function} add shows a line, gets its kind, the text and buttons
     */
    connectionBanner(add) {
        const {session, config} = this;
        const {state} = session;
        if (state === 'offline') {
            add('warning', t('offline_text'));
        } else if (state === 'ended') {
            add(
                'warning',
                t('ended_text'),
                h('a.btn.btn-sm.btn-secondary', {href: config.links.login, target: '_blank'}, t('login')),
                h(
                    'button.btn.btn-sm.btn-secondary',
                    {
                        type: 'button',
                        click: async() => {
                            await session.retry();
                            if (session.state === 'ended') {
                                toast(t('ended_still'), 'warning');
                            }
                        }
                    },
                    t('again')
                )
            );
        } else if (state === 'refused') {
            add(
                'danger',
                session.reason || t('refused_text'),
                h(
                    'button.btn.btn-sm.btn-secondary',
                    {
                        type: 'button',
                        click: () => {
                            // They stay in the browser: the new page tries once more, for example after the work was opened again.
                            session.pending = [];
                            window.location.reload();
                        }
                    },
                    t('reload')
                )
            );
        }
    }

    /**
     * Shows what somebody has to know at the moment.
     */
    drawBanners() {
        const {session, config} = this;
        const {info} = session;
        const list = [];
        const add = (kind, text, ...more) => list.push(h(`div.csp-banner.csp-banner-${kind}`, {}, h('span', {}, text), more));
        this.connectionBanner(add);
        if (config.template) {
            this.banners.replaceChildren(...list);
            return;
        }
        if (info.frozen) {
            add(
                'info',
                t('frozen_text'),
                config.facilitates
                    ? h('button.btn.btn-sm.btn-secondary', {type: 'button', click: () => this.act('reopen')}, t('reopen'))
                    : null
            );
        } else if (info.closed) {
            add('info', t('closed_text'));
        } else if (info.timelock && info.timelock - info.now < 86400) {
            add(
                'info',
                t(
                    'closes',
                    new Date(info.timelock * 1000).toLocaleString(document.documentElement.lang, {
                        dateStyle: 'short',
                        timeStyle: 'short'
                    })
                )
            );
        }
        if (config.jigsaw && info.phase === 1 && info.roomphase === 1) {
            add(
                'info',
                info.phaseend
                    ? t(
                          'alone_until',
                          new Date(info.phaseend * 1000).toLocaleString(document.documentElement.lang, {
                              dateStyle: 'short',
                              timeStyle: 'short'
                          })
                      )
                    : t('alone_text')
            );
        } else if (config.jigsaw && info.phase === 2 && info.roomphase === 1) {
            add('info', t('draft_text'));
        }
        if (this.following !== null) {
            const person = session.people.get(session.peers.get(this.following)?.user);
            add(
                'info',
                t('following', person?.name || ''),
                h('button.btn.btn-sm.btn-secondary', {type: 'button', click: () => this.setFollowing(null)}, t('stop'))
            );
        }
        if (info.shown) {
            add('live', t(config.facilitates ? 'shown_teacher' : 'shown_text'));
            this.spotButton?.setAttribute('aria-pressed', 'true');
        } else {
            this.spotButton?.setAttribute('aria-pressed', 'false');
        }
        this.banners.replaceChildren(...list);
        this.drawStage();
    }

    /**
     * Shows the workspace in the spotlight above the own one.
     */
    drawStage() {
        const {spotlight} = this.session.info;
        const {config} = this;
        if (config.embed || config.facilitates) {
            return;
        }
        if (!spotlight) {
            this.stage?.remove();
            this.stage = null;
            this.skipped = 0;
        } else if (!this.stage && this.skipped !== spotlight.room) {
            const hide = () => {
                this.skipped = spotlight.room;
                this.stage.remove();
                this.stage = null;
            };
            this.stage = h(
                'section.csp-stage',
                {'aria-label': t('spotlight')},
                h(
                    'div.csp-stage-head',
                    {},
                    icon('screen'),
                    h('strong', {}, t('spotlight_of', spotlight.name)),
                    h('button.btn.btn-sm.btn-secondary', {type: 'button', click: hide}, t('spotlight_leave'))
                ),
                h('iframe', {src: spotlight.url, title: t('spotlight_of', spotlight.name)})
            );
            this.root.append(this.stage);
        }
    }

    /**
     * Opens the workspace of the group.
     */
    async openGroup() {
        const body = h('p', {}, t('together_text'));
        await dialog({host: this.root, title: t('together_now'), close: t('open'), body});
        window.location.assign(`${M.cfg.wwwroot}/mod/collabspace/view.php?id=${this.config.cmid}`);
    }

    /**
     * Handles a changed state of the workspace.
     *
     * @param {object} info the state
     */
    update(info) {
        if (info.phase !== this.phase) {
            // The group phase has begun: the page opens the workspace of the group.
            this.phase = info.phase;
            this.openGroup();
        }
        if (info.edit !== this.edit) {
            this.edit = info.edit;
            this.mode.setEditable(info.edit);
            this.toolbar.hidden = !info.edit && this.config.mode === 'doc';
        }
        this.mode.refresh();
        this.drawStatus();
        this.drawBanners();
    }

    /**
     * Calls an action and takes over the new state.
     *
     * @param {string} action name of the action
     * @param {number} number value
     */
    async act(action, number = 0) {
        const answer = await attempt('mod_collabspace_room_action', {roomid: this.config.room, action, number});
        if (answer) {
            this.session.info = this.session.limit(JSON.parse(answer.info));
            this.session.emit('info', this.session.info);
        }
    }

    /**
     * Shows this workspace to everybody, or ends that.
     *
     * @param {boolean} on true to show it
     */
    async spotlight(on) {
        await this.act('spotlight', on ? 1 : 0);
        toast(t(this.session.info.shown ? 'spotlight_on' : 'spotlight_off'), 'success');
    }

    /**
     * Uses the whole window, or goes back.
     */
    focus() {
        const on = this.root.classList.toggle('csp-focus');
        document.body.classList.toggle('csp-focused', on);
        this.focusButton.replaceChildren(icon(on ? 'unfocus' : 'focus'));
        this.focusButton.title = t(on ? 'unfocus' : 'focus');
        this.focusButton.setAttribute('aria-label', this.focusButton.title);
        window.dispatchEvent(new Event('resize'));
    }

    /**
     * Tells the others what is on the own screen, so that they can follow.
     */
    present() {
        if (document.hidden || this.following !== null || !this.session.peers.size) {
            return;
        }
        let view;
        try {
            view = this.mode.viewport();
        } catch (error) {
            return;
        }
        if (JSON.stringify(view) !== this.view) {
            this.view = JSON.stringify(view);
            this.session.awareness.setLocalStateField('view', view);
        }
    }

    /**
     * Starts or ends following somebody.
     *
     * @param {number|null} client id of the browser
     */
    setFollowing(client) {
        this.following = client;
        this.lastView = null;
        this.drawPeople();
        this.drawBanners();
        this.follow();
    }

    /**
     * Moves the own screen to the place of the person who is followed. In the spotlight that is the teacher.
     */
    follow() {
        const {session, config} = this;
        const states = session.awareness.getStates();
        this.drawTalking(states);
        let client = this.following;
        if (client !== null && !session.peers.has(client)) {
            this.setFollowing(null);
            return;
        }
        if (config.embed && !config.grades && client === null) {
            client = [...session.peers].find(([, peer]) => peer.teacher)?.[0] ?? null;
        }
        const view = client === null ? null : states.get(client)?.view;
        const text = JSON.stringify(view);
        if (view && typeof view === 'object' && text !== this.lastView) {
            this.lastView = text;
            this.mode.follow(view);
        }
    }

    /**
     * Shows who is speaking.
     *
     * @param {Map} states passing states by browser
     */
    drawTalking(states) {
        const speaking = [...states]
            .filter(([client, state]) => client !== this.session.client && state.talking)
            .map(([client]) => client)
            .join();
        if (speaking !== this.speaking) {
            this.speaking = speaking;
            this.drawPeople();
        }
    }

    /**
     * Sends everything that is not saved yet.
     *
     * @return {Promise<boolean>} true if the server has it all
     */
    async save() {
        this.mode.flush?.();
        await this.session.round();
        if (this.session.unsaved()) {
            // The first exchange was under way already and did not have the last words.
            await this.session.round();
        }
        return !this.session.unsaved();
    }

    /**
     * Asks and hands in.
     */
    async handIn() {
        const {config} = this;
        const sure = await dialog({
            host: this.root,
            title: t('handin'),
            confirm: t('handin'),
            body: [h('p', {}, t('handin_text')), config.assign ? h('p', {}, t('handin_assign')) : null].filter(Boolean)
        });
        if (!sure) {
            return;
        }
        if (!(await this.save())) {
            toast(t('handin_unsaved'), 'warning');
            return;
        }
        const answer = await attempt('mod_collabspace_export_assign', {roomid: config.room}, {timeout: 60000});
        if (answer) {
            window.location.assign(answer.url);
        }
    }
}

/**
 * Starts a workspace.
 *
 * @param {string} id id of its element
 */
export const init = async id => {
    const pending = new Pending('mod_collabspace/workspace');
    const root = document.getElementById(id);
    const config = readConfig(root);
    try {
        const workspace = new Workspace(root, config, await load('core'));
        await workspace.start();
        root.classList.add('csp-ready');
    } catch (error) {
        const loading = root.querySelector('[data-region="loading"]') || h('div.csp-loading');
        root.append(loading);
        loading.replaceChildren(
            h(
                'div.csp-failed',
                {role: 'alert'},
                h('p', {}, t('startfailed')),
                h('button.btn.btn-primary', {type: 'button', click: () => window.location.reload()}, t('again'))
            )
        );
        window.console.error(error);
    }
    pending.resolve();
};
