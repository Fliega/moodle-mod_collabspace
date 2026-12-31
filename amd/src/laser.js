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
 * Pointer of a presenter in texts and code. The whiteboard has its own.
 *
 * @module     mod_collabspace/laser
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {h} from 'mod_collabspace/lib';

const LIFE = 900;

/**
 * Starts the pointer.
 *
 * @param {HTMLElement} area element with the text
 * @param {object} mode the editor, with placeOf and pointOf
 * @param {object} session the workspace
 * @return {Function} switches the own pointer on or off
 */
export const start = (area, mode, session) => {
    const canvas = h('canvas.csp-laser', {'aria-hidden': 'true'});
    const trails = new Map();
    let running = false;
    let on = false;
    document.body.append(canvas);

    const draw = () => {
        const now = performance.now();
        const ratio = window.devicePixelRatio || 1;
        if (canvas.width !== window.innerWidth * ratio || canvas.height !== window.innerHeight * ratio) {
            canvas.width = window.innerWidth * ratio;
            canvas.height = window.innerHeight * ratio;
        }
        const pen = canvas.getContext('2d');
        pen.setTransform(ratio, 0, 0, ratio, 0, 0);
        pen.clearRect(0, 0, window.innerWidth, window.innerHeight);
        pen.lineCap = 'round';
        let left = 0;
        trails.forEach(trail => {
            trail.points = trail.points.filter(point => now - point.time < LIFE);
            left += trail.points.length;
            pen.strokeStyle = trail.color;
            trail.points.forEach((point, i) => {
                const next = trail.points[i + 1] || point;
                pen.globalAlpha = 1 - (now - point.time) / LIFE;
                pen.lineWidth = 2 + 5 * pen.globalAlpha;
                pen.beginPath();
                pen.moveTo(point.x, point.y);
                pen.lineTo(next.x, next.y);
                pen.stroke();
            });
        });
        running = left > 0;
        if (running) {
            requestAnimationFrame(draw);
        } else {
            canvas.hidden = true;
        }
    };
    const add = (client, color, x, y) => {
        const trail = trails.get(client) || {points: []};
        trail.color = color;
        trail.points.push({x, y, time: performance.now()});
        trails.set(client, trail);
        canvas.hidden = false;
        if (!running) {
            running = true;
            requestAnimationFrame(draw);
        }
    };
    session.awareness.on('change', ({added, updated}) =>
        added.concat(updated).forEach(client => {
            const state = client === session.client ? null : session.awareness.getStates().get(client);
            const place = state?.laser;
            if (!place || !Number.isFinite(place.p) || !Number.isFinite(place.x) || !Number.isFinite(place.y)) {
                return;
            }
            let point = null;
            try {
                point = mode.pointOf(place);
            } catch (error) {
                return;
            }
            const box = area.getBoundingClientRect();
            if (point && point.x >= box.left && point.x <= box.right && point.y >= box.top && point.y <= box.bottom) {
                add(client, state.user.color, point.x, point.y);
            }
        })
    );
    area.addEventListener('pointermove', event => {
        if (!on) {
            return;
        }
        add(session.client, session.look(session.config.user).color, event.clientX, event.clientY);
        const place = mode.placeOf(event.clientX, event.clientY);
        if (place) {
            session.awareness.setLocalStateField('laser', place);
        }
    });
    return value => {
        on = value;
        area.classList.toggle('csp-pointing', on);
        if (!on) {
            session.awareness.setLocalStateField('laser', null);
        }
    };
};
