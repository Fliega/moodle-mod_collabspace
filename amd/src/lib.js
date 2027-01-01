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
 * Helpers of all pages: texts, elements, icons, dialogs, requests and libraries.
 *
 * @module     mod_collabspace/lib
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {add as addToast} from 'core/toast';

let texts = {};
let library = {};
const loaded = {};

/** Colours of people. Each one is readable below white text. */
export const COLOURS = [
    '#2563eb',
    '#c2410c',
    '#15803d',
    '#a21caf',
    '#b91c1c',
    '#0f766e',
    '#7c3aed',
    '#a16207',
    '#be185d',
    '#475569'
];

const ICONS = {
    bold: 'M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z',
    italic: 'M10 5h8M6 19h8M14.5 5l-5 14',
    underline: 'M7 4v7a5 5 0 0 0 10 0V4M5 20h14',
    strike: 'M4 12h16M16.5 7.5A4 4 0 0 0 12.5 5C9.5 5 8 6.5 8 8.5M7.5 16a4.5 4.5 0 0 0 4.5 3c3 0 4.5-1.5 4.5-3.5',
    code: 'M8 7l-5 5 5 5M16 7l5 5-5 5',
    codeblock: 'M3 5h18v14H3zM9.5 9.5L7 12l2.5 2.5M14.5 9.5L17 12l-2.5 2.5',
    link: 'M10 14a4 4 0 0 0 6 .4l3-3a4.2 4.2 0 0 0-6-6l-1.5 1.5M14 10a4 4 0 0 0-6-.4l-3 3a4.2 4.2 0 0 0 6 6l1.5-1.5',
    bullets: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
    numbers: 'M10 6h10M10 12h10M10 18h10M4 4.5l1.5-.7V9M4 14.5c0-1.8 2.5-1.8 2.5 0 0 1-2.5 2-2.5 3.5h2.7',
    tasks: 'M4 5h5v5H4zM4 15l1.8 1.8L9 13.5M13 7.5h7M13 16h7',
    quote: 'M5 17c2-1 3-3 3-5H5V7h5v5c0 3-1.5 5-4 6M14 17c2-1 3-3 3-5h-3V7h5v5c0 3-1.5 5-4 6',
    table: 'M3 5h18v14H3zM3 10h18M3 14.5h18M10 5v14',
    image: 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 4M15.5 9h.01',
    formula: 'M18 5H7l6 7-6 7h11',
    highlight: 'M9 13l6-9 5 4-7 8H9zM9 13l-3 5h5M4 21h16',
    left: 'M4 6h16M4 11h10M4 16h16M4 21h10',
    center: 'M4 6h16M7 11h10M4 16h16M7 21h10',
    undo: 'M8 5L4 9l4 4M4 9h10a6 6 0 0 1 0 12h-4',
    redo: 'M16 5l4 4-4 4M20 9H10a6 6 0 0 0 0 12h4',
    people:
        'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 4.3a3.5 3.5 ' +
        '0 0 1 0 6.4M18 14.5c2.2.8 3.5 2.7 3.5 5.5',
    comment: 'M4 5h16v11h-9l-4 4v-4H4z',
    question: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .8-1 1.7M12 16.5h.01',
    history: 'M4 12a8 8 0 1 0 2.5-5.8L4 8.5M4 4v4.5h4.5M12 8v4.5l3 1.8',
    focus: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
    unfocus: 'M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5',
    more: 'M4.700 12a.5.5 0 1 0 1 0 .5.5 0 1 0-1 0M11.500 12a.5.5 0 1 0 1 0 .5.5 0 1 0-1 0M18.300 12a.5.5 0 1 0 1 0 .5.5 0 1 0-1 0',
    lock: 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
    mic: 'M12 14a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v5a3 3 0 0 0 3 3zM6 11a6 6 0 0 0 12 0M12 17v4',
    screen: 'M3 4h18v12H3zM12 16v4M8 20h8',
    laser: 'M12 3v4M12 17v4M3 12h4M17 12h4M12 12h.01M6 6l2 2M18 6l-2 2M6 18l2-2M18 18l-2-2',
    eye: 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
    close: 'M6 6l12 12M18 6L6 18',
    check: 'M5 12.5l4.5 4.5L19 7.5',
    plus: 'M12 5v14M5 12h14',
    play: 'M7 4.5v15l12-7.5z',
    pause: 'M8 5v14M16 5v14',
    stop: 'M6 6h12v12H6z',
    flask: 'M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3M7.5 15h9',
    pencil: 'M4 20l1-4L16 5l3 3L8 19zM14 7l3 3',
    trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5',
    down: 'M6 9l6 6 6-6',
    send: 'M4 12l16-8-6 16-3-6z',
    flag: 'M5 21V4h12l-2 4 2 4H5',
    section: 'M4 4h16v5H4zM4 13h16M4 17h16M4 21h10',
    doc: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
    board: 'M3 4h18v13H3zM7 13c2-5 4 3 6-2 1-2 3-1 4 0M9 21l3-4 3 4',
    authors: 'M4 7h10M4 12h16M4 17h7M18 4v6M15 7h6'
};

/**
 * Takes over texts and the address of the libraries.
 *
 * @param {object} config values from the page
 */
export const setup = config => {
    texts = config.texts;
    library = {base: config.lib, version: config.version};
};

/**
 * Reads the values of a page.
 *
 * @param {HTMLElement} root element with the values
 * @return {object}
 */
export const readConfig = root => {
    const config = JSON.parse(root.querySelector('[data-region="config"]').textContent);
    setup(config);
    return config;
};

/**
 * Text in the language of the person.
 *
 * @param {string} key name of the text without the prefix
 * @param {*} [values] value, or values by name
 * @return {string}
 */
export const t = (key, values) => {
    const text = texts[key] ?? key;
    if (values === null || typeof values !== 'object') {
        return text.replaceAll('{$a}', values ?? '');
    }
    return text.replace(/\{\$a->(\w+)\}/g, (all, name) => values[name] ?? '');
};

/**
 * Creates an element. Texts are never read as markup.
 *
 * @param {string} tag name of the element, with classes after dots
 * @param {object} attributes attributes; functions become listeners
 * @param {...*} children nodes and texts
 * @return {HTMLElement}
 */
export const h = (tag, attributes = {}, ...children) => {
    const [name, ...classes] = tag.split('.');
    const element = document.createElement(name);
    if (classes.length) {
        element.className = classes.join(' ');
    }
    Object.entries(attributes).forEach(([key, value]) => {
        if (typeof value === 'function') {
            element.addEventListener(key, value);
        } else if (value === true) {
            element.setAttribute(key, '');
        } else if (value !== false && value !== null && value !== undefined) {
            element.setAttribute(key, value);
        }
    });
    element.append(...children.flat().filter(child => child !== null && child !== undefined && child !== false));
    return element;
};

/**
 * Creates an icon.
 *
 * @param {string} name name of the icon
 * @return {SVGElement}
 */
export const icon = name => {
    const space = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(space, 'svg');
    const path = document.createElementNS(space, 'path');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('class', 'csp-icon');
    svg.setAttribute('aria-hidden', 'true');
    path.setAttribute('d', ICONS[name]);
    svg.append(path);
    return svg;
};

/**
 * Creates a button with an icon.
 *
 * @param {string} name name of the icon
 * @param {string} label what the button does
 * @param {Function} click what happens
 * @param {object} [more] further attributes; with "text" the label is visible
 * @param {boolean} more.text true to show the label
 * @return {HTMLButtonElement}
 */
export const button = (name, label, click, {text = false, ...more} = {}) =>
    h(
        'button.csp-button',
        {'type': 'button', 'title': text ? null : label, 'aria-label': text ? null : label, click, ...more},
        icon(name),
        text ? h('span', {}, label) : null
    );

/**
 * Shows a short message.
 *
 * @param {string} text the message
 * @param {string} type success, info, warning or danger
 */
export const toast = (text, type = 'success') => {
    // The toast reads its message as HTML.
    addToast(h('span', {}, text).innerHTML, {type, closeButton: type !== 'success', autohide: type !== 'danger'});
};

/**
 * Time of an event in short words.
 *
 * @param {number} seconds Unix time
 * @return {string}
 */
export const ago = seconds => {
    const language = document.documentElement.lang || 'en';
    const passed = Math.round(Date.now() / 1000 - seconds);
    const format = new Intl.RelativeTimeFormat(language, {numeric: 'auto', style: 'short'});
    if (passed < 45) {
        return t('now');
    }
    if (passed < 3600) {
        return format.format(-Math.max(1, Math.round(passed / 60)), 'minute');
    }
    if (passed < 86400) {
        return format.format(-Math.round(passed / 3600), 'hour');
    }
    return new Date(seconds * 1000).toLocaleString(language, {dateStyle: 'medium', timeStyle: 'short'});
};

/**
 * Shows a dialog and waits for the answer.
 *
 * @param {object} options title, body (nodes), confirm (label), danger, and check: called before it closes, false keeps it open
 * @param {string} options.title heading
 * @param {*} options.body content
 * @param {string} options.confirm text of the button that confirms
 * @param {boolean} options.danger true for a red button
 * @param {Function} options.check returns false to keep the dialog open, or a text that says what is wrong
 * @param {HTMLElement} options.host element for the content
 * @param {string} options.close label of the button that closes it
 * @return {Promise<boolean>} true if it was confirmed
 */
export const dialog = ({title, body, confirm, danger = false, check = null, host = null, close = null}) =>
    new Promise(resolve => {
        let answer = false;
        let busy = false;
        const fault = h('p.alert.alert-danger', {role: 'alert', hidden: true});
        const id = 'csp-dialog-' + Math.random().toString(36).slice(2);
        const submit = async event => {
            event.preventDefault();
            if (busy) {
                return;
            }
            // While the check saves something, a second press of Enter must not save it again.
            busy = true;
            const result = check ? await check() : true;
            busy = false;
            fault.textContent = typeof result === 'string' ? result : '';
            fault.hidden = !fault.textContent;
            if (result === false || !fault.hidden) {
                return;
            }
            answer = true;
            box.close();
        };
        const box = h(
            'dialog.csp-dialog',
            {'aria-labelledby': id},
            h(
                'form',
                {submit},
                h('h2.csp-h', {id}, title),
                h('div.csp-dialog-body', {}, body),
                fault,
                h(
                    'div.csp-dialog-buttons',
                    {},
                    h(
                        'button.btn.btn-secondary',
                        {type: 'button', click: () => box.close()},
                        close || t(confirm ? 'cancel' : 'close')
                    ),
                    confirm ? h('button.btn.' + (danger ? 'btn-danger' : 'btn-primary'), {type: 'submit'}, confirm) : null
                )
            )
        );
        box.addEventListener('close', () => {
            box.remove();
            resolve(answer);
        });
        (host || document.body).append(box);
        box.showModal();
        box.querySelector('input, textarea, select')?.focus();
    });

/**
 * Opens a menu below a button.
 *
 * @param {HTMLElement} opener the button
 * @param {Array} items each with label, icon, and run or href; null for a line
 */
export const menu = (opener, items) => {
    const old = opener.parentElement.querySelector('.csp-menu');
    if (old) {
        old.remove();
        return;
    }
    const list = h(
        'div.csp-menu',
        {role: 'menu'},
        items
            .filter(item => item !== undefined)
            .map(item => {
                if (item === null) {
                    return h('hr');
                }
                const inside = [item.icon ? icon(item.icon) : null, h('span', {}, item.label)];
                if (item.href) {
                    return h('a', {role: 'menuitem', href: item.href, target: item.blank ? '_blank' : null}, inside);
                }
                return h(
                    'button',
                    {
                        'type': 'button',
                        'role': item.checked === undefined ? 'menuitem' : 'menuitemcheckbox',
                        'aria-checked': item.checked === undefined ? null : String(item.checked),
                        'click': () => {
                            close();
                            item.run();
                        }
                    },
                    inside
                );
            })
    );
    const close = () => {
        list.remove();
        opener.setAttribute('aria-expanded', 'false');
        document.removeEventListener('pointerdown', outside, true);
    };
    const outside = event => {
        if (!list.contains(event.target) && !opener.contains(event.target)) {
            close();
        }
    };
    list.addEventListener('keydown', event => {
        const entries = [...list.querySelectorAll('a, button')];
        const place = entries.indexOf(document.activeElement);
        const step = {ArrowDown: 1, ArrowUp: -1}[event.key];
        if (step) {
            event.preventDefault();
            entries[(place + step + entries.length) % entries.length].focus();
        } else if (event.key === 'Escape' || event.key === 'Tab') {
            event.stopPropagation();
            close();
            opener.focus();
        }
    });
    opener.setAttribute('aria-expanded', 'true');
    opener.after(list);
    document.addEventListener('pointerdown', outside, true);
    list.querySelector('a, button').focus();
};

/**
 * Loads a library of the plugin.
 *
 * @param {string} name core, doc, board, code or docx
 * @param {boolean} styles true if it has a stylesheet
 * @return {Promise<object>}
 */
export const load = (name, styles = false) => {
    loaded[name] =
        loaded[name] ||
        new Promise((resolve, reject) => {
            if (styles) {
                document.head.append(h('link', {rel: 'stylesheet', href: `${library.base}${name}.css?v=${library.version}`}));
            }
            document.head.append(
                h('script', {
                    type: 'module',
                    src: `${library.base}${name}.js?v=${library.version}`,
                    load: () => resolve(window.modCollabspaceLib[name]),
                    error: () => {
                        // The next try loads it again, for example the library for Word files after an outage.
                        delete loaded[name];
                        reject(new Error(t('loadfailed')));
                    }
                })
            );
        });
    return loaded[name];
};

/** A request that did not work. The kind is offline, ended (session) or refused. */
export class RequestError extends Error {
    /**
     * Constructor.
     *
     * @param {string} kind offline, ended or refused
     * @param {string} message text for people
     */
    constructor(kind, message) {
        super(message);
        this.kind = kind;
    }
}

const ENDED = ['servicerequireslogin', 'invalidsesskey', 'sitepolicynotagreed', 'forcepasswordchangenotice'];

// The server could not do it at this moment. The same request can work a little later.
const PASSING = [
    'busy',
    'dbconnectionfailed',
    'dmlreadexception',
    'dmltransactionexception',
    'dmlwriteexception',
    'sessioncannotobtainlock',
    'sessionwaiterr'
];

/** @type {number} Milliseconds until a request counts as lost. */
const LIMIT = 20000;

/**
 * Loads an address, but does not wait for ever.
 *
 * @param {string} address where
 * @param {object} options as for fetch
 * @param {Function} read reads the answer, which counts towards the time as well
 * @param {number} limit milliseconds until giving up
 * @return {Promise<*>}
 */
export const request = async(address, options, read, limit = LIMIT) => {
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), limit);
    try {
        return await read(await fetch(address, {credentials: 'same-origin', signal: stop.signal, ...options}));
    } finally {
        clearTimeout(timer);
    }
};

let renewing = null;

/**
 * After a new login in another tab: takes over the new session key.
 *
 * It counts only if the same person is logged in again: at a shared computer nothing may be sent in the name of the next one.
 *
 * @param {string} used key of the request that was refused
 * @return {Promise<boolean>} false if there is no new key
 */
const renewSession = async used => {
    if (M.cfg.sesskey !== used) {
        // Another request was refused at the same moment and was quicker.
        return true;
    }
    const look = async() => {
        try {
            const page = await request(window.location.href, {}, response => response.text());
            const key = page.match(/"sesskey":"([^"]+)"/)?.[1];
            const user = page.match(/"userId":"?(\d+)/)?.[1];
            if (key && key !== used && Number(user) === Number(M.cfg.userId)) {
                M.cfg.sesskey = key;
                return true;
            }
        } catch (error) {
            return false;
        }
        return false;
    };
    renewing =
        renewing ||
        look().finally(() => {
            renewing = null;
        });
    return renewing;
};

/**
 * Sends one request to a web service.
 *
 * @param {string} method name of the web service
 * @param {object} args parameters
 * @param {number} timeout milliseconds until giving up
 * @param {boolean} keepalive true to finish it after the page was left
 * @return {Promise<object>}
 */
const send = async(method, args, timeout, keepalive) => {
    let answer = null;
    try {
        answer = await request(
            `${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}&info=${method}`,
            {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify([{index: 0, methodname: method, args}]),
                keepalive
            },
            response => (response.ok ? response.json() : null),
            timeout
        );
    } catch (error) {
        answer = null;
    }
    const first = Array.isArray(answer) ? answer[0] : answer;
    if (first?.error) {
        const {errorcode, message} = first.exception || first;
        if (ENDED.includes(errorcode)) {
            throw new RequestError('ended', t('ended'));
        }
        throw new RequestError(PASSING.includes(errorcode) ? 'offline' : 'refused', message || first.error);
    }
    if (!first || !('data' in first)) {
        throw new RequestError('offline', t('noconnection'));
    }
    return first.data;
};

/**
 * Calls a web service. Unlike core/ajax it has a time limit and tells an outage from an ended session. After a new login in
 * another tab it goes on with the new session: a request without a session was not carried out, so it can be sent again.
 *
 * @param {string} method name of the web service
 * @param {object} args parameters
 * @param {object} options timeout in milliseconds, keepalive for the end of a page
 * @param {number} options.timeout milliseconds until giving up
 * @param {boolean} options.keepalive true to finish it after the page was left
 * @return {Promise<object>}
 */
export const call = async(method, args, {timeout = LIMIT, keepalive = false} = {}) => {
    const used = M.cfg.sesskey;
    try {
        return await send(method, args, timeout, keepalive);
    } catch (error) {
        if (error.kind !== 'ended' || keepalive || !(await renewSession(used))) {
            throw error;
        }
        return send(method, args, timeout, keepalive);
    }
};

/**
 * Calls a web service and shows a message if it does not work.
 *
 * @param {string} method name of the web service
 * @param {object} args parameters
 * @param {object} options as for call
 * @return {Promise<object|null>} null if it did not work
 */
export const attempt = async(method, args, options) => {
    try {
        return await call(method, args, options);
    } catch (error) {
        toast(error.message, 'danger');
        return null;
    }
};

/**
 * Saves a text or file on the computer of the person.
 *
 * @param {Blob} blob the content
 * @param {string} name name of the file
 */
export const download = (blob, name) => {
    const link = h('a', {href: URL.createObjectURL(blob), download: name.replace(/[\\/:*?"<>|]+/g, '-')});
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
};

/**
 * Bytes as base64.
 *
 * @param {Uint8Array} bytes the bytes
 * @return {string}
 */
export const toBase64 = bytes => {
    let text = '';
    for (let i = 0; i < bytes.length; i += 0x8000) {
        text += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    }
    return btoa(text);
};

/**
 * Base64 as bytes.
 *
 * @param {string} text the text
 * @return {Uint8Array}
 */
export const fromBase64 = text => Uint8Array.from(atob(text), letter => letter.charCodeAt(0));

/**
 * True if the page is shown in dark colours.
 *
 * @return {boolean}
 */
export const isDark = () => {
    const parts = getComputedStyle(document.body).backgroundColor.match(/[\d.]+/g) || [255, 255, 255];
    return parts.length < 4 || Number(parts[3]) > 0 ? (Number(parts[0]) + Number(parts[1]) + Number(parts[2])) / 3 < 110 : false;
};

/**
 * Picture or initials of a person.
 *
 * @param {object} person name, initials, picture and colour
 * @param {string} tag element with classes
 * @param {object} attributes further attributes
 * @return {HTMLElement}
 */
export const avatar = (person, tag = 'span', attributes = {}) =>
    h(
        `${tag}.csp-avatar.csp-c${person.colour}`,
        {title: person.name, ...attributes},
        person.picture ? h('img', {src: person.picture, alt: ''}) : h('span', {'aria-hidden': 'true'}, person.initials),
        h('span.visually-hidden', {}, person.name)
    );
