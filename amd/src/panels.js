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
 * Side panel of a workspace: comments, people, questions of the tutor and versions.
 *
 * @module     mod_collabspace/panels
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ago, attempt, avatar, button, call, dialog, h, icon, t, toast} from 'mod_collabspace/lib';
import {REMOTE} from 'mod_collabspace/sync';

/** Side panel. */
export default class Panels {
    /**
     * Constructor.
     *
     * @param {object} place host (panel), rail (buttons), session, config, root and mode (function)
     * @param {HTMLElement} place.host element for the content
     * @param {HTMLElement} place.rail element for the buttons
     * @param {object} place.session the workspace
     * @param {object} place.config values of the page
     * @param {HTMLElement} place.root element of the whole workspace
     * @param {Function} place.mode gets the editor
     * @param {Function} place.onFollow follows somebody
     */
    constructor({host, rail, session, config, root, mode, onFollow}) {
        Object.assign(this, {host, rail, session, config, root, mode, onFollow});
        this.comments = session.doc.getMap('comments');
        this.feedback = config.feedback;
        this.versions = config.versions;
        this.cards = [];
        this.open = null;
        this.buttons = {};
        this.badges = {};
        const names = [
            ['comments', 'comment'],
            ['people', 'people']
        ];
        if (config.tutor) {
            names.push(['tutor', 'question']);
        }
        if (!config.template) {
            names.push(['versions', 'history']);
        }
        names.forEach(([name, sign]) => {
            this.badges[name] = h('span.csp-badge', {hidden: true});
            this.buttons[name] = button(sign, t('panel_' + name), () => this.toggle(name), {'aria-expanded': 'false'});
            this.buttons[name].append(this.badges[name]);
            rail.append(this.buttons[name]);
        });
        this.comments.observe((event, transaction) => {
            if ((!transaction.local || transaction.origin === REMOTE) && this.open !== 'comments') {
                this.news('comments');
            }
            this.changed();
        });
        session.on('peers', () => this.open === 'people' && this.draw());
        session.on('people', () => this.changed());
        session.on('info', () => this.changed());
        session.on('cards', cards => {
            const first = !this.cards.length && this.open !== 'tutor';
            this.cards.push(...cards.filter(card => !this.cards.some(old => old.id === card.id)));
            if (config.tutor && !(first && cards.every(card => card.time < Date.now() / 1000 - 120))) {
                this.news('tutor');
            }
            if (this.open === 'tutor') {
                this.draw();
            }
        });
    }

    /**
     * Shows that there is something new.
     *
     * @param {string} name name of the panel
     */
    news(name) {
        if (this.open !== name && this.badges[name]) {
            this.badges[name].hidden = false;
        }
    }

    /**
     * Opens or closes a panel.
     *
     * @param {string} name name of the panel
     * @param {boolean} stay true to leave it open
     */
    toggle(name, stay = false) {
        const last = this.open;
        this.open = this.open === name && !stay ? null : name;
        Object.entries(this.buttons).forEach(([key, element]) =>
            element.setAttribute('aria-expanded', String(key === this.open))
        );
        this.host.hidden = !this.open;
        this.root.classList.toggle('csp-with-panel', Boolean(this.open));
        if (this.open) {
            this.badges[name].hidden = true;
            this.draw();
            if (last !== name) {
                this.host.querySelector('h2')?.focus();
            }
        } else {
            this.buttons[last]?.focus();
        }
    }

    /**
     * Draws the open panel again.
     */
    draw() {
        if (!this.open) {
            return;
        }
        const top = this.host.scrollTop;
        // Every conversation has a field of its own, and somebody can have begun an answer in several of them.
        const drafts = [...this.host.querySelectorAll('textarea[data-draft]')].map(field => ({
            key: field.dataset.draft,
            value: field.value,
            place: document.activeElement === field ? [field.selectionStart, field.selectionEnd] : null
        }));
        this.host.replaceChildren(
            h(
                'div.csp-panel-head',
                {},
                h('h2.csp-h', {tabindex: '-1'}, t('panel_' + this.open)),
                button('close', t('close'), () => this.toggle(this.open))
            ),
            ...this[this.open + 'View']()
        );
        drafts.forEach(({key, value, place}) => {
            const field = this.host.querySelector(`textarea[data-draft="${CSS.escape(key)}"]`);
            if (field) {
                field.value = value;
                if (place) {
                    field.focus();
                    field.setSelectionRange(...place);
                }
            }
        });
        this.host.scrollTop = top;
    }

    /**
     * After a change of the comments: draws marks and panel.
     */
    changed() {
        this.mode()?.mark(this.marks());
        this.draw();
    }

    /**
     * Conversations of the workspace. The author is whoever owns the change, not what an entry says.
     *
     * @return {Array}
     */
    threads() {
        const threads = new Map();
        const entries = [];
        this.comments.forEach((value, key) => {
            if (value && typeof value === 'object') {
                entries.push([key, value, this.session.author(this.comments._map.get(key).id.client)]);
            }
        });
        entries
            .filter(([key]) => !key.includes(':'))
            .forEach(([key, value, person]) => {
                threads.set(key, {id: key, ...value, person, replies: [], done: false});
            });
        entries
            .filter(([key]) => key.includes(':'))
            .forEach(([key, value, person]) => {
                const thread = threads.get(key.split(':')[0]);
                if (thread && key.endsWith(':done')) {
                    thread.done = value.done === true;
                } else if (thread) {
                    thread.replies.push({...value, person});
                }
            });
        threads.forEach(thread => thread.replies.sort((a, b) => a.time - b.time));
        return [...threads.values()].sort((a, b) => a.time - b.time);
    }

    /**
     * Passages that are marked in the editor.
     *
     * @return {Array} id and anchor
     */
    marks() {
        return [
            ...this.threads()
                .filter(thread => !thread.done && thread.anchor)
                .map(({id, anchor}) => ({id, anchor})),
            ...this.feedback.filter(row => row.anchor).map(row => ({id: 'g' + row.id, anchor: row.anchor, feedback: true}))
        ];
    }

    /**
     * Shows the comment that belongs to a passage.
     *
     * @param {string} id the comment
     */
    show(id) {
        this.toggle('comments', true);
        const card = this.host.querySelector(`[data-thread="${CSS.escape(id)}"]`);
        card?.scrollIntoView({block: 'center'});
        card?.classList.add('csp-flash');
    }

    /**
     * Text of a comment.
     *
     * @param {object} entry person, time and text
     * @return {HTMLElement}
     */
    entry(entry) {
        const person = entry.person || {name: '', initials: '?', colour: 9};
        return h(
            'div.csp-comment',
            {},
            avatar(person),
            h(
                'div',
                {},
                h('div.csp-comment-head', {}, h('strong', {}, person.name), h('time', {}, ago(entry.time))),
                h('p', {}, String(entry.text ?? ''))
            )
        );
    }

    /**
     * Quoted passage that leads to its place.
     *
     * @param {object} thread anchor and quote
     * @return {HTMLElement|null}
     */
    quote(thread) {
        return thread.quote
            ? h(
                  'button.csp-quote',
                  {
                      type: 'button',
                      title: t('comment_show'),
                      click: () => {
                          if (!this.mode().reveal(thread.anchor)) {
                              toast(t('comment_gone'), 'info');
                          }
                      }
                  },
                  thread.quote
              )
            : null;
    }

    /**
     * Comments.
     *
     * @return {Array}
     */
    commentsView() {
        const edit = this.session.info.edit;
        const add = (key, value) => this.comments.set(key, {...value, time: Math.floor(Date.now() / 1000)});
        const threads = this.threads();
        const card = thread =>
            h(
                'article.csp-thread',
                {'data-thread': thread.id},
                this.quote(thread),
                this.entry(thread),
                thread.replies.map(reply => this.entry(reply)),
                edit && !thread.done
                    ? h(
                          'form.csp-reply',
                          {
                              submit: event => {
                                  event.preventDefault();
                                  const field = event.target.querySelector('textarea');
                                  const text = field.value.trim();
                                  field.value = '';
                                  if (text) {
                                      add(`${thread.id}:r${Math.random().toString(36).slice(2, 10)}`, {
                                          text: text.slice(0, 4000)
                                      });
                                  }
                              }
                          },
                          h('textarea.form-control', {
                              'rows': 1,
                              'placeholder': t('reply'),
                              'aria-label': t('reply'),
                              'data-draft': thread.id,
                              'keydown': event => {
                                  if (event.key === 'Enter' && !event.shiftKey) {
                                      event.preventDefault();
                                      event.target.form.requestSubmit();
                                  }
                              }
                          }),
                          button('send', t('send'), event => event.currentTarget.form.requestSubmit())
                      )
                    : null,
                edit
                    ? h(
                          'button.csp-link',
                          {type: 'button', click: () => this.comments.set(`${thread.id}:done`, {done: !thread.done})},
                          t(thread.done ? 'comment_reopen' : 'comment_done')
                      )
                    : null
            );
        const open = threads.filter(thread => !thread.done);
        const done = threads.filter(thread => thread.done);
        return [
            edit || this.config.grades
                ? h(
                      'div.csp-panel-actions',
                      {},
                      edit ? button('comment', t('comment_new'), () => this.write(false), {text: true}) : null,
                      this.config.grades ? button('flag', t('feedback_new'), () => this.write(true), {text: true}) : null
                  )
                : null,
            ...this.feedbackView(),
            ...open.map(card),
            !open.length && !this.feedback.length ? h('p.csp-empty', {}, t('comments_none')) : null,
            done.length ? h('details', {}, h('summary', {}, t('comments_done', done.length)), done.map(card)) : null
        ].filter(Boolean);
    }

    /**
     * Comments of graders.
     *
     * @return {Array}
     */
    feedbackView() {
        return this.feedback.map(row =>
            h(
                'article.csp-thread.csp-thread-feedback',
                {'data-thread': 'g' + row.id},
                this.quote(row),
                h('div.csp-comment-head', {}, icon('flag'), h('strong', {}, row.name), h('time', {}, ago(row.time))),
                row.criterion ? h('span.csp-chip', {}, row.criterion) : null,
                h('p', {}, row.text),
                row.own
                    ? h(
                          'button.csp-link',
                          {
                              type: 'button',
                              click: async() => {
                                  if (
                                      await attempt('mod_collabspace_save_feedback', {
                                          roomid: this.config.room,
                                          id: row.id,
                                          comment: ''
                                      })
                                  ) {
                                      this.feedback = this.feedback.filter(entry => entry !== row);
                                      this.changed();
                                  }
                              }
                          },
                          t('delete')
                      )
                    : null
            )
        );
    }

    /**
     * Asks for a new comment.
     *
     * @param {boolean} grading true for a comment of a grader
     */
    async write(grading) {
        const place = this.mode().anchor();
        if (!place && grading) {
            toast(this.mode().needs, 'info');
            return;
        }
        const field = h('textarea.form-control', {rows: 4, id: 'csp-comment', maxlength: 4000});
        const choice =
            grading && this.config.criteria.length
                ? h(
                      'select.form-select',
                      {id: 'csp-criterion'},
                      h('option', {value: ''}, t('criterion_none')),
                      this.config.criteria.map(name => h('option', {value: name}, name))
                  )
                : null;
        const save = async() => {
            const text = field.value.trim();
            const time = Math.floor(Date.now() / 1000);
            if (!grading) {
                this.comments.set('c' + Math.random().toString(36).slice(2, 12), {text, time, ...place});
                return true;
            }
            const criterion = choice ? choice.value : '';
            try {
                // The dialog stays open until the server has the comment, so that its text is not lost in an outage.
                const {id} = await call('mod_collabspace_save_feedback', {
                    roomid: this.config.room,
                    comment: text,
                    criterion,
                    anchor: JSON.stringify(place.anchor),
                    quote: place.quote
                });
                const name = this.session.people.get(this.config.user).name;
                this.feedback = this.feedback.filter(row => row.id !== id);
                this.feedback.push({id, own: true, name, criterion, text, time, ...place});
                return true;
            } catch (error) {
                return error.message;
            }
        };
        const sure = await dialog({
            host: this.root,
            title: t(grading ? 'feedback_new' : 'comment_new'),
            confirm: t('save'),
            check: () => (field.value.trim() === '' ? false : save()),
            body: [
                place ? h('blockquote.csp-quote', {}, place.quote) : h('p.csp-hint', {}, this.mode().needs),
                choice ? [h('label', {'for': 'csp-criterion'}, t('criterion')), choice] : [],
                h('label', {'for': 'csp-comment'}, t('comment_text')),
                field
            ].flat()
        });
        if (!sure) {
            return;
        }
        this.changed();
        this.toggle('comments', true);
    }

    /**
     * People and their roles.
     *
     * @return {Array}
     */
    peopleView() {
        const {session, config} = this;
        const here = new Map([[config.user, null]]);
        session.peers.forEach((peer, client) => peer.user !== config.user && here.set(peer.user, client));
        const person = (id, client) => {
            const data = session.people.get(id);
            return data
                ? h(
                      'li',
                      {},
                      avatar(data),
                      h('span', {}, data.name, id === config.user ? h('small', {}, ' ' + t('you')) : null),
                      client ? button('eye', t('follow', data.name), () => this.onFollow(client)) : null
                  )
                : null;
        };
        const away = [...session.people.keys()].filter(id => !here.has(id));
        return [
            h('h3.csp-h', {}, t('here_now')),
            h(
                'ul.csp-people',
                {},
                [...here].map(([id, client]) => person(id, client))
            ),
            away.length ? h('h3.csp-h', {}, t('worked_here')) : null,
            away.length
                ? h(
                      'ul.csp-people',
                      {},
                      away.map(id => person(id, null))
                  )
                : null,
            ...this.rolesView()
        ].filter(Boolean);
    }

    /**
     * Roles with their people.
     *
     * @return {Array}
     */
    rolesView() {
        const {roles} = this.session.info;
        if (!roles.length) {
            return [];
        }
        const members = [...new Set(roles.flatMap(role => role.people))];
        return [
            h('h3.csp-h', {}, t('roles')),
            h('p.csp-hint', {}, t(this.config.facilitates ? 'roles_teacher' : 'roles_hint')),
            ...roles.map(role =>
                h(
                    'div.csp-role',
                    {},
                    h('strong', {}, role.name),
                    h(
                        'div',
                        {},
                        members.map(id => {
                            const has = role.people.includes(id);
                            const name = this.session.nameOf(id) || '?';
                            if (!this.config.facilitates) {
                                return has ? h('span.csp-chip', {}, name) : null;
                            }
                            return h(
                                'button.csp-chip' + (has ? '.csp-chip-on' : ''),
                                {
                                    'type': 'button',
                                    'aria-pressed': String(has),
                                    'click': async() => {
                                        const answer = await attempt('mod_collabspace_room_action', {
                                            roomid: this.config.room,
                                            action: 'role',
                                            text: role.name,
                                            number: id
                                        });
                                        if (answer) {
                                            this.session.info = this.session.limit(JSON.parse(answer.info));
                                            this.session.emit('info', this.session.info);
                                        }
                                    }
                                },
                                name
                            );
                        })
                    )
                )
            )
        ];
    }

    /**
     * Questions of the tutor.
     *
     * @return {Array}
     */
    tutorView() {
        const ask = button(
            'question',
            t('tutor_ask'),
            async() => {
                if (!this.config.tutorready && !(await this.acceptPolicy())) {
                    return;
                }
                ask.disabled = true;
                wait.hidden = false;
                const card = await attempt('mod_collabspace_ask_tutor', {roomid: this.config.room}, {timeout: 120000});
                ask.disabled = false;
                wait.hidden = true;
                if (card) {
                    this.cards.push({...card, time: Math.floor(Date.now() / 1000)});
                    this.draw();
                }
            },
            {text: true}
        );
        const wait = h('p.csp-hint', {hidden: true, role: 'status'}, t('tutor_wait'));
        return [
            h('p.csp-hint', {}, t('tutor_hint')),
            this.session.info.edit ? h('div.csp-panel-actions', {}, ask) : null,
            wait,
            ...[...this.cards]
                .sort((a, b) => b.id - a.id)
                .map(card =>
                    h(
                        'article.csp-thread.csp-thread-tutor',
                        {},
                        h(
                            'div.csp-comment-head',
                            {},
                            icon('question'),
                            h('strong', {}, t('tutor')),
                            h('time', {}, ago(card.time))
                        ),
                        h('p', {}, card.content)
                    )
                ),
            this.cards.length ? null : h('p.csp-empty', {}, t('tutor_none'))
        ].filter(Boolean);
    }

    /**
     * Shows the terms of the site for AI and waits for the consent of the person.
     *
     * @return {Promise<boolean>}
     */
    async acceptPolicy() {
        const text = h('div.csp-policy');
        // Text of Moodle itself, not of a person.
        text.innerHTML = this.config.policy;
        const yes = await dialog({host: this.root, title: t('policy'), confirm: t('policy_accept'), body: text});
        if (!yes || !(await attempt('core_ai_set_policy_status', {contextid: this.config.contextid}))) {
            return false;
        }
        this.config.tutorready = true;
        return true;
    }

    /**
     * Named versions.
     *
     * @return {Array}
     */
    versionsView() {
        const {config, session} = this;
        const save = async() => {
            const field = h('input.form-control', {id: 'csp-version', maxlength: 100});
            const store = async() => {
                const name = field.value.trim();
                if (!name) {
                    return false;
                }
                await session.round();
                try {
                    await call('mod_collabspace_room_action', {roomid: config.room, action: 'version', text: name});
                } catch (error) {
                    return error.message;
                }
                this.versions.unshift({id: 0, name, user: config.user, time: Math.floor(Date.now() / 1000)});
                return true;
            };
            await dialog({
                host: this.root,
                title: t('version_new'),
                confirm: t('save'),
                check: store,
                body: [h('label', {'for': 'csp-version'}, t('version_name')), field]
            });
            this.draw();
        };
        return [
            h('p.csp-hint', {}, t('versions_hint')),
            session.info.edit ? h('div.csp-panel-actions', {}, button('plus', t('version_new'), save, {text: true})) : null,
            h(
                'ul.csp-versions',
                {},
                this.versions.map(version =>
                    h(
                        'li',
                        {},
                        h('strong', {}, version.name),
                        h('small', {}, `${session.people.get(version.user)?.name || ''} \u00b7 ${ago(version.time)}`),
                        version.id && (config.facilitates || version.user === config.user)
                            ? button('trash', t('delete'), async() => {
                                  if (
                                      await attempt('mod_collabspace_room_action', {
                                          roomid: config.room,
                                          action: 'unversion',
                                          number: version.id
                                      })
                                  ) {
                                      this.versions = this.versions.filter(entry => entry !== version);
                                      this.draw();
                                  }
                              })
                            : null
                    )
                )
            ),
            this.versions.length ? null : h('p.csp-empty', {}, t('versions_none')),
            config.links.replay ? h('p', {}, h('a', {href: config.links.replay}, t('replay_open'))) : null
        ].filter(Boolean);
    }
}
