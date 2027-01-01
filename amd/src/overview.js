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
 * Class view: all workspaces at a glance, renewed every few seconds.
 *
 * @module     mod_collabspace/overview
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ago, attempt, button, call, dialog, h, icon, readConfig, t} from 'mod_collabspace/lib';

const PAUSE = 8000;

/**
 * Card of one workspace.
 *
 * @param {object} room figures of the workspace
 * @param {object} config values of the page
 * @param {Function} spotlight shows a workspace to everybody
 * @return {HTMLElement}
 */
const drawCard = (room, config, spotlight) => {
    const preview = h('div.csp-peek', {'aria-hidden': 'true', 'inert': true});
    // The server writes this markup new from the values of the workspace.
    preview.innerHTML = room.preview;
    const flags = [
        room.shown ? h('span.csp-chip.csp-chip-live', {}, icon('screen'), t('spotlight')) : null,
        room.frozen ? h('span.csp-chip', {}, icon('lock'), t('handedin')) : null,
        room.stalled ? h('span.csp-chip.csp-chip-warning', {}, icon('flag'), t('stalled')) : null,
        room.flags ? h('span.csp-chip', {}, icon('flag'), t('pastes', room.flags)) : null
    ].filter(Boolean);
    return h(
        'article.csp-room' + (room.stalled ? '.csp-room-stalled' : ''),
        {},
        h(
            'div.csp-room-head',
            {},
            h('h3.csp-h', {}, room.url ? h('a', {href: room.url}, room.name) : room.name),
            h('span.csp-online' + (room.online ? '.csp-online-on' : ''), {}, t('online', room.online))
        ),
        room.preview ? preview : h('div.csp-peek.csp-peek-empty', {}, t('nothing_yet')),
        h('div.csp-chips', {}, flags),
        h(
            'ul.csp-members',
            {},
            room.members.map(person =>
                h(
                    'li' + (person.online ? '.csp-here' : ''),
                    {title: person.name},
                    h('span', {'aria-hidden': 'true'}, person.initials),
                    h('span.visually-hidden', {}, `${person.name}, ${person.share} %, ${t(person.online ? 'here_now' : 'away')}`),
                    h('i', {style: `height: ${Math.max(2, person.share)}%`})
                )
            ),
            room.more ? h('li', {}, '+' + room.more) : null
        ),
        h(
            'div.csp-room-foot',
            {},
            h('span', {}, room.edited ? ago(room.edited) : ''),
            room.together === null ? '' : h('span', {title: t('together_hint')}, t('together_share', room.together))
        ),
        h(
            'div.csp-room-actions',
            {},
            room.url ? h('a.btn.btn-secondary.btn-sm', {href: room.url}, t('open')) : null,
            room.url && config.urls.replay && room.edited
                ? h('a.btn.btn-secondary.btn-sm', {href: `${config.urls.replay}&room=${room.room}`}, t('replay'))
                : null,
            room.url && config.spotlights && !config.alone
                ? button('screen', t(room.shown ? 'spotlight_end' : 'spotlight'), () => spotlight(room), {
                      'aria-pressed': String(room.shown)
                  })
                : null
        )
    );
};

/**
 * Starts the class view.
 *
 * @param {string} id id of its element
 */
export const init = id => {
    const root = document.getElementById(id);
    const config = readConfig(root);
    let {rooms} = config;
    let filter = 'all';
    const grid = h('div.csp-rooms');
    const state = h('span.csp-hint', {role: 'status'});
    const summary = h('div.csp-summary');
    const filters = h('div.csp-filters', {'role': 'group', 'aria-label': t('show')});
    const tests = {
        all: () => true,
        online: room => room.online > 0,
        stalled: room => room.stalled,
        empty: room => !room.edited,
        done: room => room.frozen
    };

    const spotlight = async room => {
        const answer = await attempt('mod_collabspace_room_action', {
            roomid: room.room,
            action: 'spotlight',
            number: room.shown ? 0 : 1
        });
        if (answer) {
            rooms.forEach(entry => {
                // The list can have been loaded anew in the meantime, so the entries are other objects than the one of the button.
                entry.shown = entry.room === room.room && !room.shown;
            });
            draw();
        }
    };
    const draw = () => {
        const focused = document.activeElement?.closest('.csp-room')
            ? [...grid.querySelectorAll('a, button')].indexOf(document.activeElement)
            : -1;
        const list = rooms.filter(tests[filter]);
        grid.replaceChildren(...list.map(room => drawCard(room, config, spotlight)));
        if (!list.length) {
            const none = config.groups ? 'nogroups' : 'nobody';
            grid.append(h('p.csp-empty', {}, t(rooms.length ? 'nothingfound' : none)));
        }
        if (focused >= 0) {
            grid.querySelectorAll('a, button')[focused]?.focus();
        }
        const count = name => rooms.filter(tests[name]).length;
        summary.replaceChildren(
            ...[
                ['rooms', rooms.length],
                ['online_people', rooms.reduce((sum, room) => sum + room.online, 0)],
                ['stalled', count('stalled')],
                ['handedin', count('done')]
            ].map(([name, value]) => h('div', {}, h('strong', {}, String(value)), h('span', {}, t(name))))
        );
        filters.replaceChildren(
            ...Object.keys(tests).map(name =>
                h(
                    'button.csp-chip' + (name === filter ? '.csp-chip-on' : ''),
                    {
                        'type': 'button',
                        'aria-pressed': String(name === filter),
                        'click': () => {
                            filter = name;
                            draw();
                        }
                    },
                    `${t('filter_' + name)} (${count(name)})`
                )
            )
        );
    };
    const startGroups = async() => {
        const sure = await dialog({title: t('group_start'), confirm: t('group_start'), body: h('p', {}, t('group_start_text'))});
        const any = rooms.find(room => room.room);
        if (sure && any && (await attempt('mod_collabspace_room_action', {roomid: any.room, action: 'groupphase'}))) {
            window.location.reload();
        }
    };
    root.querySelector('[data-region="loading"]').remove();
    root.append(
        ...[
            h('div.csp-classhead', {}, h('h2.csp-h', {}, t('overview')), state),
            config.alone
                ? h(
                      'div.csp-banner.csp-banner-info',
                      {},
                      h(
                          'span',
                          {},
                          config.phaseend
                              ? t(
                                    'alone_until',
                                    new Date(config.phaseend * 1000).toLocaleString(document.documentElement.lang, {
                                        dateStyle: 'short',
                                        timeStyle: 'short'
                                    })
                                )
                              : t('alone_teacher')
                      ),
                      config.starts && rooms.some(room => room.room)
                          ? h('button.btn.btn-sm.btn-primary', {type: 'button', click: startGroups}, t('group_start'))
                          : null
                  )
                : null,
            summary,
            filters,
            grid
        ].filter(Boolean)
    );
    draw();

    let failures = 0;
    let timer = null;
    let busy = false;
    let ended = false;
    const renew = async() => {
        if (busy) {
            return;
        }
        clearTimeout(timer);
        busy = true;
        if (!document.hidden) {
            try {
                rooms = JSON.parse((await call('mod_collabspace_overview', {cmid: config.cmid})).rooms);
                failures = 0;
                ended = false;
                state.textContent = '';
                draw();
            } catch (error) {
                failures++;
                ended = error.kind === 'ended';
                state.textContent = error.message;
            }
        }
        busy = false;
        if (!ended) {
            // After the login has ended, requests from here would disturb the new login in another tab or window.
            timer = setTimeout(renew, Math.min(60000, PAUSE * 2 ** Math.min(failures, 3)));
        }
    };
    timer = setTimeout(renew, PAUSE);
    document.addEventListener('visibilitychange', () => !document.hidden && renew());
    window.addEventListener('focus', () => ended && renew());
};
