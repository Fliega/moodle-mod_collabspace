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
 * List that opens at the cursor: people after "@" and blocks after "/".
 *
 * @module     mod_collabspace/popup
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {h, icon} from 'mod_collabspace/lib';

/**
 * Handlers for the suggestion plugin of the editor.
 *
 * @param {Function} empty text for no result
 * @return {Function}
 */
export const suggestionList = empty => () => {
    let box = null;
    let items = [];
    let chosen = 0;
    let props = null;

    const choose = place => {
        if (items[place]) {
            props.command(items[place]);
        }
    };
    const draw = () => {
        items = props.items;
        chosen = Math.min(chosen, Math.max(0, items.length - 1));
        box.replaceChildren(
            ...items.map((item, i) =>
                h(
                    'button.csp-popup-item',
                    {
                        'type': 'button',
                        'role': 'option',
                        'aria-selected': String(i === chosen),
                        'pointerdown': event => {
                            event.preventDefault();
                            choose(i);
                        }
                    },
                    item.icon ? icon(item.icon) : h(`span.csp-dot.csp-c${item.colour ?? 9}`),
                    h('span', {}, item.label),
                    item.hint ? h('small', {}, item.hint) : null
                )
            )
        );
        if (!items.length) {
            box.append(h('p.csp-hint', {}, empty()));
        }
        const place = props.clientRect?.();
        if (place) {
            const height = box.offsetHeight;
            const below = place.bottom + height + 12 < window.innerHeight;
            box.style.left = Math.max(8, Math.min(place.left, window.innerWidth - box.offsetWidth - 8)) + 'px';
            box.style.top = (below ? place.bottom + 6 : Math.max(8, place.top - height - 6)) + 'px';
        }
        box.querySelector('[aria-selected="true"]')?.scrollIntoView({block: 'nearest'});
    };

    return {
        onStart: next => {
            props = next;
            chosen = 0;
            box = h('div.csp-popup', {role: 'listbox'});
            (next.editor.view.dom.closest('.csp') || document.body).append(box);
            draw();
        },
        onUpdate: next => {
            props = next;
            draw();
        },
        onKeyDown: ({event}) => {
            const step = {ArrowDown: 1, ArrowUp: -1}[event.key];
            if (step && items.length) {
                chosen = (chosen + step + items.length) % items.length;
                draw();
                return true;
            }
            if ((event.key === 'Enter' || event.key === 'Tab') && items.length) {
                choose(chosen);
                return true;
            }
            if (event.key === 'Escape') {
                box.hidden = true;
                return true;
            }
            return false;
        },
        onExit: () => box?.remove()
    };
};
