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
 * Plays how a workspace came about.
 *
 * @module     mod_collabspace/replay
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {attempt, avatar, button, fromBase64, h, icon, load, readConfig, t} from 'mod_collabspace/lib';
import Pending from 'core/pending';

const EVERY = 80;

/**
 * Loads all steps.
 *
 * @param {object} config values of the page
 * @return {Promise<object>} steps and versions
 */
const loadSteps = async config => {
    const steps = [];
    let answer = null;
    do {
        answer = await attempt(
            'mod_collabspace_history',
            {roomid: config.room, after: steps.length ? steps[steps.length - 1].seq : 0},
            {timeout: 90000}
        );
        if (!answer) {
            return null;
        }
        steps.push(...answer.steps);
    } while (answer.more && answer.steps.length);
    return {steps, versions: answer.versions};
};

/**
 * Starts the player.
 *
 * @param {string} id id of its element
 */
export const init = async id => {
    const pending = new Pending('mod_collabspace/replay');
    const root = document.getElementById(id);
    const config = readConfig(root);
    const source = {doc: 'mod_collabspace/mode_doc', board: 'mod_collabspace/mode_board', code: 'mod_collabspace/mode_code'}[
        config.mode
    ];
    const [{Y}, module, data] = await Promise.all([load('core'), import(source), loadSteps(config)]).catch(() => [{}]);
    const loading = root.querySelector('[data-region="loading"]');
    if (!data || !data.steps.length) {
        loading.replaceChildren(t(data ? 'nothing_yet' : 'startfailed'));
        pending.resolve();
        return;
    }
    loading.remove();
    const {steps, versions} = data;
    const people = new Map(config.people.map(person => [person.id, person]));
    const owners = new Map(config.owners.map(([client, user]) => [client, user]));
    const colourOf = client => people.get(owners.get(client))?.colour ?? null;

    const host = h('div.csp-host');
    const slider = h('input.csp-slider', {
        'type': 'range',
        'min': 1,
        'max': steps.length,
        'step': 1,
        'value': steps.length,
        'aria-label': t('replay_position')
    });
    const when = h('span.csp-when', {role: 'status'});
    const who = h('span.csp-who');
    const speed = h(
        'select.csp-select',
        {'aria-label': t('replay_speed')},
        [1, 2, 4, 10].map(value => h('option', {value}, `${value}\u00d7`))
    );
    const play = button('play', t('replay_play'), () => toggle());
    const ticks = h('div.csp-ticks', {'aria-hidden': 'true'});
    const jump = h(
        'select.csp-select',
        {
            'aria-label': t('panel_versions'),
            'change': () => {
                const place = steps.findIndex(step => step.seq >= Number(jump.value));
                if (place >= 0) {
                    show(place + 1);
                }
            }
        },
        h('option', {value: 0}, t('panel_versions')),
        versions.map(version => h('option', {value: version.seq}, version.name))
    );
    root.append(
        h('div.csp-player', {}, play, h('div.csp-track', {}, slider, ticks), when, who, speed, versions.length ? jump : ''),
        ticks,
        h(
            'div.csp-legend',
            {},
            config.people.map(person => h('span', {}, h(`span.csp-dot.csp-c${person.colour}`), person.name))
        ),
        h('div.csp-body', {}, h('div.csp-main', {}, host))
    );
    root.classList.add('csp-authors');
    steps.forEach((step, i) => {
        if (steps.length < 400 || i % Math.ceil(steps.length / 400) === 0) {
            ticks.append(
                h(`i.csp-c${people.get(step.user)?.colour ?? 9}`, {style: `left: ${(100 * i) / Math.max(1, steps.length - 1)}%`})
            );
        }
    });

    const viewer = await module.createViewer({host, config});
    const frames = new Map();
    let doc = new Y.Doc();
    let at = 0;
    let timer = null;

    /**
     * Shows the state after a number of steps.
     *
     * @param {number} target number of steps
     */
    const show = target => {
        if (target < at) {
            // Yjs only goes forward. A stored state near the target makes going back quick.
            const base = Math.floor(target / EVERY) * EVERY;
            const near = frames.has(base) ? base : 0;
            doc = new Y.Doc();
            at = near;
            if (near) {
                Y.applyUpdate(doc, frames.get(near));
            }
        }
        while (at < target) {
            Y.applyUpdate(doc, fromBase64(steps[at].data));
            at++;
            if (at % EVERY === 0 && !frames.has(at)) {
                frames.set(at, Y.encodeStateAsUpdate(doc));
            }
        }
        viewer.show(doc, colourOf, at === steps.length);
        const step = steps[at - 1];
        slider.value = at;
        when.textContent = new Date(step.time * 1000).toLocaleString(document.documentElement.lang, {
            dateStyle: 'medium',
            timeStyle: 'short'
        });
        slider.setAttribute('aria-valuetext', when.textContent);
        const person = people.get(step.user);
        who.replaceChildren(...(person ? [avatar(person), person.name] : [t(step.user ? 'nobody' : 'several')]));
    };
    const stop = () => {
        clearTimeout(timer);
        timer = null;
        play.replaceChildren(icon('play'));
        play.title = t('replay_play');
        play.setAttribute('aria-label', play.title);
    };
    const next = () => {
        if (at >= steps.length) {
            stop();
            return;
        }
        show(at + 1);
        // Pauses in the work are cut short, but stay visible as pauses.
        const gap = at < steps.length ? steps[at].time - steps[at - 1].time : 0;
        timer = setTimeout(next, Math.min(900, 90 + gap * 25) / Number(speed.value));
    };
    const toggle = () => {
        if (timer) {
            stop();
            return;
        }
        if (at >= steps.length) {
            show(1);
        }
        play.replaceChildren(icon('pause'));
        play.title = t('replay_pause');
        play.setAttribute('aria-label', play.title);
        timer = setTimeout(next, 200);
    };
    slider.addEventListener('input', () => {
        stop();
        show(Number(slider.value));
    });
    show(steps.length);
    root.classList.add('csp-ready');
    pending.resolve();
};
