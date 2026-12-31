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
 * Code lab: files, editor, output and tests.
 *
 * @module     mod_collabspace/mode_code
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {button, dialog, download, h, icon, isDark, load, t} from 'mod_collabspace/lib';
import Runner from 'mod_collabspace/runner';

const ENDINGS = {
    py: 'python',
    js: 'javascript',
    mjs: 'javascript',
    json: 'javascript',
    sql: 'sql',
    html: 'html',
    htm: 'html',
    css: 'css',
    tex: 'latex'
};
const RUNS = ['python', 'javascript', 'html'];

/**
 * Files in their order.
 *
 * @param {object} map the map of files
 * @return {Array} id, name, language and order
 */
const filesOf = map => {
    const list = [];
    map.forEach((file, id) => {
        if (file && typeof file.name === 'string' && /^\w{1,40}$/.test(id)) {
            list.push({id, ...file});
        }
    });
    return list.sort((a, b) => (a.order || 0) - (b.order || 0) || (a.id < b.id ? -1 : 1));
};

/**
 * Highlighting of a language.
 *
 * @param {object} lib the library
 * @param {string} name name of the language
 * @return {Array}
 */
const languageOf = (lib, name) => (lib.languages[name] ? [lib.languages[name]()] : []);

/**
 * Colours the text by its author.
 *
 * @param {object} lib the library
 * @param {object} text the shared text
 * @param {Function} colourOf gets a client id, returns the number of a colour or null
 * @return {object} decorations
 */
const authorMarks = (lib, text, colourOf) => {
    const marks = [];
    let position = 0;
    for (let item = text._start; item; item = item.right) {
        if (!item.deleted && item.countable) {
            const colour = colourOf(item.id.client);
            if (colour !== null) {
                marks.push(lib.view.Decoration.mark({'class': `csp-by csp-c${colour}`}).range(position, position + item.length));
            }
            position += item.length;
        }
    }
    return lib.view.Decoration.set(marks);
};

/**
 * Starts the code lab.
 *
 * @param {object} place host, toolbar, session and config
 * @param {HTMLElement} place.host element for the content
 * @param {HTMLElement} place.toolbar element for the tools
 * @param {object} place.session the workspace
 * @param {object} place.config values of the page
 * @param {HTMLElement} place.root element of the whole workspace
 * @param {Function} place.onMark opens the comment of a marked passage
 * @return {Promise<object>} what the workspace can do with it
 */
export const create = async({host, toolbar, session, config, root, onMark}) => {
    const lib = await load('code');
    const {Y, doc, awareness} = session;
    const {EditorState, Compartment, StateField, StateEffect} = lib.state;
    const {EditorView, keymap, Decoration} = lib.view;
    const files = doc.getMap('files');
    const editable = new Compartment();
    const colours = new Compartment();
    const theme = () => (isDark() ? lib.oneDark : []);
    const effect = StateEffect.define();
    const managers = new Map();
    let current = null;
    let view = null;
    let marks = [];
    let authors = false;

    const textOf = id => doc.getText('codetext:' + id);
    const absolute = relative => Y.createAbsolutePositionFromRelativePosition(Y.createRelativePositionFromJSON(relative), doc);
    const decorations = () => {
        if (authors) {
            return authorMarks(lib, textOf(current.id), client => session.author(client)?.colour ?? null);
        }
        const list = marks
            .filter(mark => mark.anchor.file === current?.id && mark.anchor.from && mark.anchor.to)
            .map(mark => {
                const [from, to] = [absolute(mark.anchor.from), absolute(mark.anchor.to)];
                return from && to && from.index < to.index
                    ? Decoration.mark({
                          'class': `csp-marked${mark.feedback ? ' csp-marked-feedback' : ''}`,
                          attributes: {'data-mark': mark.id}
                      }).range(from.index, to.index)
                    : null;
            })
            .filter(Boolean);
        return Decoration.set(list, true);
    };
    const field = StateField.define({
        create: () => Decoration.none,
        update: (value, transaction) =>
            transaction.effects.some(entry => entry.is(effect)) || (authors && transaction.docChanged)
                ? decorations()
                : value.map(transaction.changes),
        provide: entry => EditorView.decorations.from(entry)
    });
    const redraw = () => view?.dispatch({effects: effect.of(null)});

    const tabs = h('div.csp-tabs', {'role': 'group', 'aria-label': t('files')});
    const editorHost = h('div.csp-code-editor');
    const output = h('div.csp-output-text', {'tabindex': '0', 'role': 'log', 'aria-label': t('output')});
    const input = h('textarea.form-control', {rows: 2, id: 'csp-stdin', spellcheck: 'false'});
    const preview = h('iframe.csp-html', {sandbox: 'allow-scripts', title: t('preview'), hidden: true});
    const note = h('span.csp-hint', {role: 'status'});
    host.append(
        tabs,
        h(
            'div.csp-code',
            {},
            editorHost,
            h(
                'div.csp-output',
                {},
                h(
                    'div.csp-output-head',
                    {},
                    h('strong', {}, t('output')),
                    note,
                    button('trash', t('output_clear'), () => {
                        output.replaceChildren();
                        note.textContent = '';
                    })
                ),
                output,
                preview,
                h('details', {}, h('summary', {}, t('input')), h('label.visually-hidden', {'for': 'csp-stdin'}, t('input')), input)
            )
        )
    );

    const open = file => {
        if (current?.id === file.id && view && current.language === file.language) {
            current = file;
            return;
        }
        current = file;
        view?.destroy();
        editorHost.replaceChildren();
        if (!managers.has(file.id)) {
            managers.set(file.id, new Y.UndoManager(textOf(file.id)));
        }
        const undoManager = managers.get(file.id);
        view = new EditorView({
            parent: editorHost,
            state: EditorState.create({
                doc: textOf(file.id).toString(),
                extensions: [
                    // The undo of the shared text comes first, so that nobody undoes the work of others.
                    keymap.of([
                        {
                            key: 'Mod-z',
                            run: () => {
                                undoManager.undo();
                                return true;
                            }
                        },
                        {
                            key: 'Mod-y',
                            run: () => {
                                undoManager.redo();
                                return true;
                            }
                        },
                        {
                            key: 'Mod-Shift-z',
                            run: () => {
                                undoManager.redo();
                                return true;
                            }
                        },
                        {
                            key: 'Mod-Enter',
                            run: () => {
                                run(false);
                                return true;
                            }
                        }
                    ]),
                    lib.basicSetup,
                    keymap.of([lib.commands.indentWithTab]),
                    ...languageOf(lib, file.language),
                    // Python code is indented by four spaces, the editor would take two.
                    lib.language.indentUnit.of(file.language === 'python' ? '    ' : '  '),
                    colours.of(theme()),
                    lib.yCollab(textOf(file.id), awareness, {undoManager}),
                    editable.of([EditorState.readOnly.of(!session.info.edit), EditorView.editable.of(session.info.edit)]),
                    field,
                    EditorView.lineWrapping,
                    EditorView.contentAttributes.of({'aria-label': file.name}),
                    EditorView.domEventHandlers({
                        paste: event => {
                            const text = event.clipboardData.getData('text/plain');
                            session.pasted(text.length, session.copied === text);
                        },
                        copy: () => {
                            const {from, to} = view.state.selection.main;
                            session.copied = view.state.sliceDoc(from, to);
                        },
                        click: event => {
                            const mark = event.target.closest?.('[data-mark]');
                            if (mark) {
                                onMark(mark.dataset.mark);
                            }
                        }
                    })
                ]
            })
        });
        awareness.setLocalStateField('file', file.id);
        redraw();
        drawTabs();
    };

    const taken = (name, except) => filesOf(files).some(file => file.name === name && file.id !== except);
    const askName = async(title, name, except) => {
        const field2 = h('input.form-control', {id: 'csp-file', maxlength: 60});
        const fault = h('p.text-danger', {role: 'alert'});
        field2.value = name;
        const check = () => {
            const value = field2.value.trim();
            const ok = /^[^\\/:*?"<>|]+\.\w+$/.test(value) && !taken(value, except);
            fault.textContent = ok ? '' : t('file_fault');
            return ok;
        };
        const answer = await dialog({
            host: root,
            title,
            confirm: t('apply'),
            check,
            body: [h('label', {'for': 'csp-file'}, t('file_name')), field2, fault]
        });
        return answer ? field2.value.trim() : null;
    };
    const languageFor = name => ENDINGS[name.split('.').pop().toLowerCase()] || 'text';
    const addFile = async() => {
        const name = await askName(t('file_new'), '', null);
        if (name) {
            const id = 'f' + Math.random().toString(36).slice(2, 12);
            files.set(id, {name, language: languageFor(name), order: Date.now()});
            open(filesOf(files).find(file => file.id === id));
        }
    };
    const rename = async file => {
        const name = await askName(t('file_rename'), file.name, file.id);
        if (name) {
            files.set(file.id, {name, language: languageFor(name), order: file.order});
        }
    };
    const remove = async file => {
        const sure = await dialog({
            host: root,
            title: t('file_delete'),
            confirm: t('delete'),
            danger: true,
            body: h('p', {}, t('file_delete_sure', file.name))
        });
        if (sure) {
            files.delete(file.id);
        }
    };
    const drawTabs = () => {
        const list = filesOf(files);
        const here = new Map();
        awareness.getStates().forEach((state, client) => {
            if (client !== session.client && state.user && state.file) {
                here.set(state.file, (here.get(state.file) || []).concat(session.people.get(state.user.id) || []));
            }
        });
        tabs.replaceChildren(
            ...list.map(file =>
                h(
                    'span.csp-tab' + (file.id === current?.id ? '.csp-tab-open' : ''),
                    {},
                    h(
                        'button',
                        {
                            'type': 'button',
                            'aria-pressed': String(file.id === current?.id),
                            'click': () => open(file),
                            'dblclick': () => session.info.edit && rename(file)
                        },
                        file.name,
                        (here.get(file.id) || [])
                            .slice(0, 4)
                            .map(person => h(`span.csp-dot.csp-c${person.colour}`, {title: person.name}))
                    ),
                    file.id === current?.id && session.info.edit
                        ? [
                              button('pencil', t('file_rename'), () => rename(file)),
                              list.length > 1 ? button('trash', t('file_delete'), () => remove(file)) : null
                          ]
                        : null
                )
            ),
            session.info.edit ? button('plus', t('file_new'), addFile) : ''
        );
        const language = current?.language;
        const runs = RUNS.includes(language) && (language !== 'python' || config.python);
        runButton.hidden = !runs;
        testButton.hidden = !runs || language === 'html';
    };

    const show = (text, stream) => {
        output.append(h(`div.csp-line${stream === 'err' ? '.csp-line-error' : ''}`, {}, text));
        output.scrollTop = output.scrollHeight;
    };
    const setRunning = value => {
        runButton.disabled = value;
        testButton.disabled = value;
        stopButton.hidden = !value;
    };
    const runner = new Runner(config, message => {
        switch (message.type) {
            case 'loading':
                note.textContent = t(message.first ? 'run_loading' : 'running');
                break;
            case 'ready':
                note.textContent = t('running');
                break;
            case 'output':
                show(String(message.text), message.stream);
                break;
            case 'tests': {
                const results = Array.isArray(message.results) ? message.results : [];
                const good = results.filter(result => result[1]).length;
                output.append(
                    h(
                        'div.csp-tests' + (good === results.length && good ? '.csp-tests-good' : ''),
                        {},
                        h('strong', {}, results.length ? t('tests_result', {good, all: results.length}) : t('tests_none')),
                        results.map(([name, ok, trace]) =>
                            h(
                                'details.' + (ok ? 'csp-good' : 'csp-bad'),
                                {open: !ok},
                                h(
                                    'summary',
                                    {},
                                    icon(ok ? 'check' : 'close'),
                                    h('span.visually-hidden', {}, t(ok ? 'test_good' : 'test_bad')),
                                    ' ' + name
                                ),
                                trace ? h('pre', {}, String(trace)) : null
                            )
                        )
                    )
                );
                output.scrollTop = output.scrollHeight;
                break;
            }
            case 'done':
                setRunning(false);
                note.textContent = message.ok ? t('run_done', (Number(message.ms) / 1000).toFixed(2)) : t('run_failed');
        }
    });
    const run = tests => {
        if (!current || runner.busy || !RUNS.includes(current.language)) {
            return;
        }
        const all = filesOf(files);
        output.replaceChildren();
        preview.hidden = current.language !== 'html';
        output.hidden = !preview.hidden;
        if (current.language === 'html') {
            const css = all
                .filter(file => file.language === 'css')
                .map(file => textOf(file.id).toString())
                .join('\n');
            preview.srcdoc =
                `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; ` +
                `script-src 'unsafe-inline'; img-src data:"><style>${css.replaceAll('</', '<\\/')}</style>` +
                textOf(current.id).toString();
            note.textContent = '';
            return;
        }
        let main = current;
        if (tests) {
            // Tests are usually in a file of their own, also when the program is open.
            main = all.find(file => file.language === current.language && /^test_|[._]test\.|_test\./.test(file.name)) || current;
        }
        setRunning(true);
        runner.run({
            language: current.language,
            files: Object.fromEntries(all.map(file => [file.name, textOf(file.id).toString()])),
            main: main.name,
            input: input.value,
            tests
        });
    };
    const runButton = button('play', t('run'), () => run(false), {text: true});
    const testButton = button('flask', t('run_tests'), () => run(true), {text: true});
    const stopButton = button(
        'stop',
        t('run_stop'),
        () => {
            runner.stop();
            setRunning(false);
            note.textContent = t('run_stopped');
        },
        {text: true, hidden: true}
    );
    runButton.classList.add('csp-button-main');
    toolbar.append(
        h('div.csp-tools', {}, runButton, testButton, stopButton),
        h(
            'div.csp-tools',
            {},
            button('undo', t('undo'), () => managers.get(current?.id)?.undo()),
            button('redo', t('redo'), () => managers.get(current?.id)?.redo())
        )
    );

    const choose = () => {
        const list = filesOf(files);
        const same = list.find(file => file.id === current?.id);
        if (same) {
            open(same);
        } else if (list.length) {
            open(list[0]);
        }
        drawTabs();
    };
    files.observe(choose);
    awareness.on('change', () => drawTabs());
    choose();
    new MutationObserver(() => view?.dispatch({effects: colours.reconfigure(theme())})).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-bs-theme', 'class']
    });
    return {
        element: editorHost,
        setEditable: value => {
            view?.dispatch({effects: editable.reconfigure([EditorState.readOnly.of(!value), EditorView.editable.of(value)])});
            drawTabs();
        },
        refresh: () => {
            drawTabs();
            redraw();
        },
        anchor: () => {
            const {from, to} = view.state.selection.main;
            const text = textOf(current.id);
            const relative = position => Y.relativePositionToJSON(Y.createRelativePositionFromTypeIndex(text, position));
            return from === to
                ? null
                : {
                      anchor: {file: current.id, from: relative(from), to: relative(to)},
                      quote: view.state.sliceDoc(from, to).slice(0, 280)
                  };
        },
        needs: t('comment_select'),
        reveal: anchor => {
            const file = filesOf(files).find(entry => entry.id === anchor.file);
            const from = file && anchor.from ? absolute(anchor.from) : null;
            if (!from) {
                return false;
            }
            open(file);
            view.dispatch({effects: EditorView.scrollIntoView(from.index, {y: 'center'})});
            return true;
        },
        mark: list => {
            marks = list;
            redraw();
        },
        authors: value => {
            authors = value;
            redraw();
        },
        viewport: () => ({
            file: current?.id,
            line: view ? view.state.doc.lineAt(view.lineBlockAtHeight(view.scrollDOM.scrollTop).from).number : 1
        }),
        follow: place => {
            const file = filesOf(files).find(entry => entry.id === place.file);
            if (file) {
                open(file);
                const line = view.state.doc.line(Math.max(1, Math.min(view.state.doc.lines, Number(place.line) || 1)));
                view.dispatch({effects: EditorView.scrollIntoView(line.from, {y: 'start'})});
            }
        },
        placeOf: (x, y) => {
            const position = view?.posAtCoords({x, y}, false);
            const box = position === null || position === undefined ? null : view.coordsAtPos(position);
            return box ? {f: current.id, p: position, x: Math.round(x - box.left), y: Math.round(y - box.top)} : null;
        },
        pointOf: place => {
            const box = place.f === current?.id ? view.coordsAtPos(Math.min(place.p, view.state.doc.length)) : null;
            return box ? {x: box.left + place.x, y: box.top + place.y} : null;
        },
        formats: {file: () => current && download(new Blob([textOf(current.id).toString()], {type: 'text/plain'}), current.name)},
        focus: () => view?.focus()
    };
};

/**
 * Starts a view that shows a state of the past.
 *
 * @param {object} place host and config
 * @param {HTMLElement} place.host element for the content
 * @return {Promise<object>} show(doc, colourOf)
 */
export const createViewer = async({host}) => {
    const lib = await load('code');
    const {EditorView} = lib.view;
    const tabs = h('div.csp-tabs', {'role': 'group', 'aria-label': t('files')});
    const place = h('div.csp-code-editor');
    let chosen = null;
    let shown = '';
    let view = null;
    let last = null;
    host.append(tabs, place);
    const show = (doc, colourOf) => {
        last = [doc, colourOf];
        const files = filesOf(doc.getMap('files'));
        // The file with the newest change opens by itself, until somebody chooses one.
        const file = files.find(entry => entry.id === chosen) || files[0];
        tabs.replaceChildren(
            ...files.map(entry =>
                h(
                    'span.csp-tab' + (entry === file ? '.csp-tab-open' : ''),
                    {},
                    h(
                        'button',
                        {
                            'type': 'button',
                            'aria-pressed': String(entry === file),
                            'click': () => {
                                chosen = entry.id;
                                show(...last);
                            }
                        },
                        entry.name
                    )
                )
            )
        );
        if (!file) {
            view?.destroy();
            view = null;
            return;
        }
        const text = doc.getText('codetext:' + file.id);
        const extensions = [
            lib.basicSetup,
            ...languageOf(lib, file.language),
            ...(isDark() ? [lib.oneDark] : []),
            EditorView.lineWrapping,
            EditorView.editable.of(false),
            EditorView.decorations.of(authorMarks(lib, text, colourOf)),
            EditorView.contentAttributes.of({'aria-label': file.name})
        ];
        const state = lib.state.EditorState.create({doc: text.toString(), extensions});
        if (view && shown === file.id) {
            const top = view.scrollDOM.scrollTop;
            view.setState(state);
            view.scrollDOM.scrollTop = top;
        } else {
            view?.destroy();
            view = new EditorView({parent: place, state});
        }
        shown = file.id;
    };
    return {show};
};
