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
 * Whiteboard. Every shape is one entry of a map, so that two people can change different shapes at the same time.
 *
 * @module     mod_collabspace/mode_board
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {button, dialog, download, h, isDark, load, request, t} from 'mod_collabspace/lib';
import {readAddress, uploadPicture} from 'mod_collabspace/media';
import {REMOTE} from 'mod_collabspace/sync';

const PAUSE = 160;
/** @type {number} Milliseconds until a picture that could not be sent or loaded is tried again. */
const AGAIN = 15000;
const LANGUAGES = {
    en: 'en',
    de: 'de-DE',
    fr: 'fr-FR',
    it: 'it-IT',
    es: 'es-ES',
    pt: 'pt-PT',
    nl: 'nl-NL',
    pl: 'pl-PL',
    ru: 'ru-RU',
    tr: 'tr-TR',
    ja: 'ja-JP',
    ar: 'ar-SA',
    he: 'he-IL',
    cs: 'cs-CZ',
    da: 'da-DK',
    fi: 'fi-FI',
    sv: 'sv-SE',
    uk: 'uk-UA'
};

/**
 * Loads the library. Its fonts come from this site, not from the network of the maker.
 *
 * @param {object} config values of the page
 * @return {Promise<object>}
 */
const loadBoard = config => {
    window.EXCALIDRAW_ASSET_PATH = config.lib;
    return load('board', true);
};

/**
 * Shapes of a shared document, in the order in which they are drawn.
 *
 * @param {object} map the map of shapes
 * @return {Array}
 */
const shapesOf = map => {
    const list = [];
    map.forEach(shape => {
        if (shape && typeof shape === 'object' && typeof shape.id === 'string' && typeof shape.type === 'string') {
            list.push(shape);
        }
    });
    return list.sort((a, b) => {
        const [x, y] = [String(a.index || ''), String(b.index || '')];
        if (x === y) {
            return a.id < b.id ? -1 : 1;
        }
        return x < y ? -1 : 1;
    });
};

/**
 * Loads pictures that a board needs.
 *
 * @param {object} config values of the page
 * @param {object} files the map of pictures
 * @param {object} api the whiteboard
 * @param {Set} known pictures that are loaded already
 */
const loadPictures = (config, files, api, known) => {
    const show = async(entry, id) => {
        if (known.has(id) || !/^[0-9a-f]{40}\.\w+$/.test(entry?.file || '')) {
            return;
        }
        known.add(id);
        try {
            const blob = await request(config.media + entry.file, {}, response => response.blob(), 120000);
            if (!blob.type.startsWith('image/')) {
                // A page about an outage or a login instead of the picture.
                throw new Error(blob.type);
            }
            api.addFiles([{id, dataURL: await readAddress(blob), mimeType: blob.type, created: Date.now()}]);
        } catch (error) {
            known.delete(id);
            setTimeout(() => show(entry, id), AGAIN);
        }
    };
    files.forEach(show);
};

/**
 * Draws the whiteboard.
 *
 * @param {object} lib the library
 * @param {HTMLElement} host where
 * @param {object} config values of the page
 * @param {object} properties of the component
 * @return {Promise<object>} api and draw(properties)
 */
const mount = async(lib, host, config, properties) => {
    const {React, createRoot, excalidraw} = lib;
    const {Excalidraw, MainMenu, WelcomeScreen} = excalidraw;
    const root = createRoot(host);
    let given = {};
    const api = await new Promise(resolve => {
        const element = () =>
            React.createElement(
                Excalidraw,
                {
                    excalidrawAPI: resolve,
                    theme: isDark() ? 'dark' : 'light',
                    langCode: LANGUAGES[config.lang.split('-')[0]] || 'en',
                    aiEnabled: false,
                    validateEmbeddable: false,
                    UIOptions: {
                        canvasActions: {
                            loadScene: false,
                            saveToActiveFile: false,
                            'export': false,
                            toggleTheme: false,
                            saveAsImage: true
                        }
                    },
                    ...given
                },
                React.createElement(
                    MainMenu,
                    null,
                    React.createElement(MainMenu.DefaultItems.SearchMenu),
                    React.createElement(MainMenu.DefaultItems.SaveAsImage),
                    React.createElement(MainMenu.DefaultItems.ChangeCanvasBackground),
                    React.createElement(MainMenu.DefaultItems.Help)
                ),
                given.viewModeEnabled
                    ? null
                    : React.createElement(WelcomeScreen, null, React.createElement(WelcomeScreen.Hints.ToolbarHint))
            );
        mount.draw = more => {
            given = {...given, ...more};
            root.render(element());
        };
        mount.draw(properties);
    });
    const {draw} = mount;
    return {api, draw};
};

/**
 * Starts the whiteboard.
 *
 * @param {object} place host, toolbar, session and config
 * @param {HTMLElement} place.host element for the content
 * @param {HTMLElement} place.toolbar element for the tools
 * @param {object} place.session the workspace
 * @param {object} place.config values of the page
 * @param {HTMLElement} place.root element of the whole workspace
 * @return {Promise<object>} what the workspace can do with it
 */
export const create = async({host, toolbar, session, config, root}) => {
    const lib = await loadBoard(config);
    const {reconcileElements, CaptureUpdateAction, exportToBlob, exportToSvg, restoreElements} = lib.excalidraw;
    const {doc, awareness} = session;
    const elements = doc.getMap('elements');
    const files = doc.getMap('files');
    const known = new Map();
    const pictures = new Set();
    const uploading = new Set();
    let waiting = null;
    let timer = null;

    const note = shape => known.set(shape.id, `${shape.version}:${shape.versionNonce}`);
    const write = () => {
        clearTimeout(timer);
        timer = null;
        if (!waiting || !session.info.edit) {
            return;
        }
        const changed = waiting.filter(
            shape => known.get(shape.id) !== `${shape.version}:${shape.versionNonce}` && (known.has(shape.id) || !shape.isDeleted)
        );
        waiting = null;
        if (!changed.length) {
            return;
        }
        doc.transact(
            () =>
                changed.forEach(shape => {
                    note(shape);
                    elements.set(shape.id, JSON.parse(JSON.stringify(shape)));
                }),
            'csp-board'
        );
    };
    const savePictures = (current, quiet = false) =>
        Object.values(current).forEach(async file => {
            if (pictures.has(file.id) || uploading.has(file.id) || files.has(file.id) || !session.info.edit) {
                return;
            }
            uploading.add(file.id);
            const name = await fetch(file.dataURL)
                .then(response => response.blob())
                .then(blob => uploadPicture(config, blob, quiet))
                .catch(() => false);
            if (name) {
                pictures.add(file.id);
                files.set(file.id, {file: name, mimeType: file.mimeType});
            } else if (name === null) {
                // The others do not see the picture yet. A refused one stays in the list, so that it is not sent with each stroke.
                setTimeout(() => {
                    uploading.delete(file.id);
                    savePictures({[file.id]: file}, true);
                }, AGAIN);
            }
        });
    const start = shapesOf(elements);
    start.forEach(note);
    const {api, draw} = await mount(lib, host, config, {
        initialData: {elements: restoreElements(start, null), scrollToContent: true},
        viewModeEnabled: !session.info.edit,
        isCollaborating: !config.template,
        onChange: (shapes, state, current) => {
            waiting = shapes;
            timer = timer || setTimeout(write, PAUSE);
            savePictures(current);
            const selected = JSON.stringify(state.selectedElementIds);
            if (selected !== draw.selected) {
                draw.selected = selected;
                awareness.setLocalStateField('selected', state.selectedElementIds);
            }
        },
        onPointerUpdate: ({pointer, button: pressed}) => {
            awareness.setLocalStateField('pointer', {
                x: Math.round(pointer.x),
                y: Math.round(pointer.y),
                tool: pointer.tool,
                button: pressed
            });
        },
        onPaste: data => {
            const length = (data.text || '').length;
            session.pasted(length, Boolean(data.elements));
            return true;
        }
    });

    /** Takes over what others have drawn. */
    const receive = () => {
        write();
        const remote = shapesOf(elements);
        remote.forEach(note);
        const merged = reconcileElements(
            api.getSceneElementsIncludingDeleted(),
            restoreElements(remote, null),
            api.getAppState()
        );
        api.updateScene({elements: merged, captureUpdate: CaptureUpdateAction.NEVER});
    };
    elements.observe((event, transaction) => {
        if (!transaction.local || transaction.origin === REMOTE) {
            receive();
        }
    });
    files.observe(() => loadPictures(config, files, api, pictures));
    loadPictures(config, files, api, pictures);

    if (start.length) {
        api.scrollToContent(undefined, {fitToViewport: true, viewportZoomFactor: 0.8, maxZoom: 1, animate: false});
    }

    const drawPeople = () => {
        const people = new Map();
        awareness.getStates().forEach((state, client) => {
            const {pointer} = state;
            if (client === session.client || !state.user) {
                return;
            }
            people.set(String(client), {
                pointer:
                    pointer && Number.isFinite(pointer.x) && Number.isFinite(pointer.y)
                        ? {x: pointer.x, y: pointer.y, tool: pointer.tool === 'laser' ? 'laser' : 'pointer'}
                        : undefined,
                button: pointer?.button === 'down' ? 'down' : 'up',
                selectedElementIds: state.selected && typeof state.selected === 'object' ? state.selected : {},
                username: state.user.name,
                color: {background: state.user.color, stroke: state.user.color},
                id: String(state.user.id)
            });
        });
        api.updateScene({collaborators: people});
    };
    awareness.on('change', drawPeople);
    new MutationObserver(() => draw({theme: isDark() ? 'dark' : 'light'})).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-bs-theme', 'class']
    });

    const picture = async kind => {
        const options = {
            elements: api.getSceneElements(),
            files: api.getFiles(),
            appState: {exportBackground: true, viewBackgroundColor: '#ffffff'}
        };
        const blob =
            kind === 'svg'
                ? new Blob([(await exportToSvg(options)).outerHTML], {type: 'image/svg+xml'})
                : await exportToBlob({
                      ...options,
                      mimeType: 'image/png',
                      getDimensions: (width, height) => ({width: width * 2, height: height * 2, scale: 2})
                  });
        download(blob, `${config.name}.${kind}`);
    };
    const describe = async() => {
        const list = shapesOf(elements).filter(shape => !shape.isDeleted);
        const texts = list.filter(shape => shape.type === 'text' && shape.text);
        const label = id => texts.find(shape => shape.containerId === id)?.text || '';
        const arrows = list
            .filter(shape => (shape.type === 'arrow' || shape.type === 'line') && shape.startBinding && shape.endBinding)
            .map(shape => `${label(shape.startBinding.elementId) || '?'} \u2192 ${label(shape.endBinding.elementId) || '?'}`);
        await dialog({
            host: root,
            title: t('board_text'),
            body: [
                h('p.csp-hint', {}, t('board_text_hint')),
                h(
                    'ul',
                    {},
                    texts.map(shape => h('li', {}, shape.text))
                ),
                arrows.length ? h('h3.csp-h', {}, t('board_links')) : null,
                h(
                    'ul',
                    {},
                    arrows.map(text => h('li', {}, text))
                )
            ]
        });
    };
    toolbar.append(
        h(
            'div.csp-tools',
            {},
            button(
                'laser',
                t('laser'),
                () => api.setActiveTool({type: api.getAppState().activeTool.type === 'laser' ? 'selection' : 'laser'}),
                {text: true}
            ),
            button(
                'focus',
                t('board_fit'),
                () => api.scrollToContent(undefined, {fitToViewport: true, viewportZoomFactor: 0.85, animate: true}),
                {text: true}
            ),
            button('doc', t('board_text'), describe, {text: true})
        )
    );
    return {
        element: host,
        ownLaser: true,
        setEditable: value => draw({viewModeEnabled: !value}),
        refresh: drawPeople,
        anchor: () => {
            const {selectedElementIds} = api.getAppState();
            const ids = Object.keys(selectedElementIds).filter(id => selectedElementIds[id]);
            const shape = api.getSceneElements().find(entry => entry.id === ids[0]);
            if (!shape) {
                return null;
            }
            const text = api.getSceneElements().find(entry => entry.containerId === shape.id)?.text || shape.text || t('shape');
            return {anchor: {shape: shape.id}, quote: text.slice(0, 280)};
        },
        needs: t('comment_shape'),
        reveal: anchor => {
            const shape = api.getSceneElements().find(entry => entry.id === anchor.shape);
            if (shape) {
                api.scrollToContent(shape, {animate: true, fitToContent: true, maxZoom: 1});
                api.updateScene({appState: {selectedElementIds: {[shape.id]: true}}, captureUpdate: CaptureUpdateAction.NEVER});
            }
            return Boolean(shape);
        },
        mark: () => null,
        authors: value => {
            // People get a frame around their shapes by the highlight of a selection.
            const people = new Map();
            if (value) {
                const colours = new Map();
                elements._map.forEach((item, id) => {
                    let first = item;
                    while (first.left) {
                        first = first.left;
                    }
                    const person = session.author(first.id.client);
                    if (person && !item.deleted) {
                        colours.set(person.id, {person, ids: {...colours.get(person.id)?.ids, [id]: true}});
                    }
                });
                colours.forEach(({person, ids}) => {
                    const {color} = session.look(person.id);
                    people.set('author' + person.id, {
                        selectedElementIds: ids,
                        username: person.name,
                        color: {background: color, stroke: color},
                        id: 'author' + person.id
                    });
                });
                api.updateScene({collaborators: people});
            } else {
                drawPeople();
            }
        },
        viewport: () => {
            const {scrollX, scrollY, zoom, width, height} = api.getAppState();
            return {
                x: width / 2 / zoom.value - scrollX,
                y: height / 2 / zoom.value - scrollY,
                w: width / zoom.value,
                h: height / zoom.value
            };
        },
        follow: view => {
            if (![view.x, view.y, view.w, view.h].every(Number.isFinite) || view.w <= 0 || view.h <= 0) {
                return;
            }
            const {width, height} = api.getAppState();
            const zoom = Math.max(0.1, Math.min(10, width / view.w, height / view.h));
            api.updateScene({
                appState: {zoom: {value: zoom}, scrollX: width / 2 / zoom - view.x, scrollY: height / 2 / zoom - view.y},
                captureUpdate: CaptureUpdateAction.NEVER
            });
        },
        flush: write,
        formats: {png: () => picture('png'), svg: () => picture('svg')},
        focus: () => host.querySelector('.excalidraw')?.focus()
    };
};

/**
 * Starts a view that shows a state of the past.
 *
 * @param {object} place host and config
 * @param {HTMLElement} place.host element for the content
 * @param {object} place.config values of the page
 * @return {Promise<object>} show(doc)
 */
export const createViewer = async({host, config}) => {
    const lib = await loadBoard(config);
    const {restoreElements} = lib.excalidraw;
    const {api} = await mount(lib, host, config, {viewModeEnabled: true, zenModeEnabled: true});
    const pictures = new Set();
    let fitted = false;
    return {
        show: (doc, colourOf, last) => {
            const shapes = restoreElements(shapesOf(doc.getMap('elements')), null);
            api.updateScene({elements: shapes});
            loadPictures(config, doc.getMap('files'), api, pictures);
            if (shapes.length && (!fitted || last)) {
                fitted = true;
                api.scrollToContent(shapes, {fitToViewport: true, viewportZoomFactor: 0.8, animate: false});
            }
        }
    };
};
