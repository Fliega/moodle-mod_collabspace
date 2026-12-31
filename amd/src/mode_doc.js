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
 * Text editor.
 *
 * @module     mod_collabspace/mode_doc
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {button, dialog, h, icon, load, menu, t, toast} from 'mod_collabspace/lib';
import {suggestionList} from 'mod_collabspace/popup';
import {uploadPicture} from 'mod_collabspace/media';

/**
 * Role of a closed section around a position.
 *
 * @param {object} doc the document
 * @param {number} position the position
 * @param {Function} open says if a role is one of the own ones
 * @return {boolean}
 */
const isClosed = (doc, position, open) => {
    const place = doc.resolve(position);
    for (let depth = place.depth; depth > 0; depth--) {
        const node = place.node(depth);
        if (node.type.name === 'zone' && node.attrs.role && !open(node.attrs.role)) {
            return true;
        }
    }
    return false;
};

/**
 * True if a change stays out of the sections of others.
 *
 * @param {object} transaction the change
 * @param {Function} open says if a role is one of the own ones
 * @return {boolean}
 */
const isAllowed = (transaction, open) =>
    transaction.steps.every((step, i) => {
        const doc = transaction.docs[i];
        let allowed = true;
        step.getMap().forEach((from, to) => {
            allowed = allowed && !isClosed(doc, from, open) && !isClosed(doc, to, open);
            doc.nodesBetween(from, to, (node, position) => {
                // Also the frame of an own section has to stay.
                if (node.type.name === 'zone' && node.attrs.role && position >= from && position + node.nodeSize <= to) {
                    allowed = false;
                }
            });
        });
        return allowed;
    });

/**
 * Builds the extensions of the editor.
 *
 * @param {object} lib the library
 * @param {object} options config, zoneView (draws a section) and others
 * @param {object} options.config values of the page
 * @param {object} options.zoneView draws a section
 * @param {object} options.editable false for a view of the past
 * @param {object} options.onFormula called for a click on a formula
 * @param {object} options.suggestions lists that open at the cursor
 * @param {object} options.placeholder text of an empty document
 * @return {Array}
 */
const extensions = (lib, {config, zoneView = null, editable = true, onFormula = null, suggestions = [], placeholder = ''}) => {
    const {Node, mergeAttributes} = lib.core;
    const Zone = Node.create({
        name: 'zone',
        group: 'block',
        content: 'block+',
        defining: true,
        isolating: true,
        addAttributes: () => ({label: {'default': ''}, role: {'default': ''}}),
        parseHTML: () => [{tag: 'section[data-zone]', getAttrs: element => ({label: element.dataset.zone, role: ''})}],
        renderHTML: ({node}) => ['section', {'data-zone': node.attrs.label}, 0],
        addNodeView: () => zoneView
    });
    const Picture = lib.Image.extend({
        addAttributes: () => ({
            file: {'default': null, parseHTML: element => element.getAttribute('data-file')},
            alt: {'default': ''}
        }),
        parseHTML: () => [{tag: 'img[data-file]'}],
        renderHTML: ({node}) => [
            'img',
            mergeAttributes({
                'data-file': node.attrs.file,
                'alt': node.attrs.alt,
                'src': /^[0-9a-f]{40}\.\w+$/.test(node.attrs.file || '') ? config.media + node.attrs.file : ''
            })
        ]
    });
    const Named = lib.Mention.extend({
        addAttributes: () => ({
            id: {
                'default': null,
                parseHTML: element => element.getAttribute('data-id'),
                renderHTML: values => ({'data-id': values.id})
            },
            label: {'default': ''}
        }),
        renderText: ({node}) => '@' + node.attrs.label,
        renderHTML: ({node}) => [
            'span',
            {'class': 'csp-mention', 'data-type': 'mention', 'data-id': node.attrs.id},
            '@' + node.attrs.label
        ]
    });
    const math = {katexOptions: {throwOnError: false, maxSize: 20, maxExpand: 200}};
    return [
        lib.StarterKit.configure({
            undoRedo: false,
            heading: {levels: [1, 2, 3]},
            trailingNode: false,
            link: {
                openOnClick: !editable,
                autolink: true,
                defaultProtocol: 'https',
                HTMLAttributes: {rel: 'noopener nofollow', target: '_blank'}
            }
        }),
        lib.TableKit.configure({table: {resizable: false}}),
        lib.TaskList,
        lib.TaskItem.configure({nested: true}),
        lib.Mathematics.configure({
            inlineOptions: {...math, onClick: (node, position) => onFormula?.(node, position)},
            blockOptions: {...math, onClick: (node, position) => onFormula?.(node, position)}
        }),
        lib.Highlight,
        lib.Subscript,
        lib.Superscript,
        lib.TextAlign.configure({types: ['heading', 'paragraph']}),
        lib.Placeholder.configure({placeholder}),
        Zone,
        Picture,
        Named.configure({suggestions})
    ];
};

/**
 * Colours text by its author: runs through the shared document and the page side by side.
 *
 * @param {object} lib the library
 * @param {object} fragment content in the shared document
 * @param {object} doc the document of the editor
 * @param {Function} colourOf gets a client id, returns the number of a colour or null
 * @return {Array} decorations
 */
const authorMarks = (lib, fragment, doc, colourOf) => {
    const marks = [];
    const walk = (parent, start) => {
        let position = start;
        for (let entry = parent._first; entry; entry = entry.right) {
            const type = entry.deleted ? null : entry.content.type;
            if (!type) {
                continue;
            }
            if (typeof type.toDelta === 'function' && !type.nodeName) {
                for (let item = type._start; item; item = item.right) {
                    if (item.deleted || item.content.str === undefined) {
                        continue;
                    }
                    const colour = colourOf(item.id.client);
                    if (colour !== null) {
                        const look = {'class': `csp-by csp-c${colour}`};
                        marks.push(lib.view.Decoration.inline(position, position + item.length, look));
                    }
                    position += item.length;
                }
            } else {
                const node = position < doc.content.size ? doc.nodeAt(position) : null;
                if (!node) {
                    return;
                }
                walk(type, position + 1);
                position += node.nodeSize;
            }
        }
    };
    walk(fragment, 0);
    return marks.filter(mark => mark.to <= doc.content.size);
};

/**
 * Asks for a formula, with a preview.
 *
 * @param {object} lib the library
 * @param {object} old latex and block
 * @param {HTMLElement} host element for the dialog
 * @return {Promise<object|null>} latex and block
 */
const askFormula = async(lib, old, host) => {
    const preview = h('div.csp-preview', {'aria-live': 'polite'});
    const draw = () => {
        preview.innerHTML = lib.katex.renderToString(input.value || '\\text{ }', {
            throwOnError: false,
            displayMode: true,
            maxSize: 20,
            maxExpand: 200
        });
    };
    const input = h('textarea.form-control', {rows: 3, id: 'csp-latex', input: draw, spellcheck: 'false'}, old.latex);
    const block = h('input.form-check-input', {type: 'checkbox', id: 'csp-latex-block'});
    block.checked = old.block;
    draw();
    const answer = await dialog({
        host,
        title: t('formula'),
        confirm: t('insert'),
        check: () => input.value.trim() !== '',
        body: [
            h('label', {'for': 'csp-latex'}, t('formula_label')),
            input,
            h('div.form-check', {}, block, h('label.form-check-label', {'for': 'csp-latex-block'}, t('formula_block'))),
            preview
        ]
    });
    return answer ? {latex: input.value.trim(), block: block.checked} : null;
};

/**
 * Starts the editor.
 *
 * @param {object} place host (for the text), toolbar, session and config
 * @param {HTMLElement} place.host element for the content
 * @param {HTMLElement} place.toolbar element for the tools
 * @param {object} place.session the workspace
 * @param {object} place.config values of the page
 * @param {HTMLElement} place.root element of the whole workspace
 * @param {Function} place.onMark opens the comment of a marked passage
 * @return {Promise<object>} what the workspace can do with the editor
 */
export const create = async({host, toolbar, session, config, root, onMark}) => {
    const lib = await load('doc', true);
    const {Y, doc, awareness} = session;
    const {Plugin, PluginKey} = lib.state;
    const {Decoration, DecorationSet} = lib.view;
    const {ysync} = lib;
    const fragment = doc.getXmlFragment('prosemirror');
    const marksKey = new PluginKey('csp-marks');
    let marks = [];
    let authors = false;
    let editor = null;

    const mine = role =>
        config.facilitates || session.info.roles.some(entry => entry.name === role && entry.people.includes(config.user));
    const holders = role =>
        (session.info.roles.find(entry => entry.name === role)?.people || []).map(id => session.nameOf(id)).filter(Boolean);
    const state = () => ysync.ySyncPluginKey.getState(editor.state);
    const toRelative = position => {
        const {type, binding} = state();
        return Y.relativePositionToJSON(ysync.absolutePositionToRelativePosition(position, type, binding.mapping));
    };
    const toAbsolute = relative => {
        const {type, binding} = state();
        return ysync.relativePositionToAbsolutePosition(doc, type, Y.createRelativePositionFromJSON(relative), binding.mapping);
    };
    const redraw = () => editor?.view.dispatch(editor.state.tr.setMeta(marksKey, true).setMeta('addToHistory', false));

    const drawMarks = editorState => {
        const list = [];
        if (authors) {
            list.push(...authorMarks(lib, fragment, editorState.doc, client => session.author(client)?.colour ?? null));
        }
        marks.forEach(mark => {
            const from = mark.anchor.from && toAbsolute(mark.anchor.from);
            const to = mark.anchor.to && toAbsolute(mark.anchor.to);
            if (typeof from === 'number' && typeof to === 'number' && from < to && to <= editorState.doc.content.size) {
                list.push(
                    Decoration.inline(from, to, {
                        'class': `csp-marked${mark.feedback ? ' csp-marked-feedback' : ''}`,
                        'data-mark': mark.id
                    })
                );
            }
        });
        return DecorationSet.create(editorState.doc, list);
    };

    const zoneView = ({node, getPos}) => {
        const label = h('span');
        const people = h('span.csp-zone-people');
        const lock = h(
            'span.csp-zone-lock',
            {title: t('zone_closed')},
            icon('lock'),
            h('span.visually-hidden', {}, t('zone_closed'))
        );
        const content = h('div.csp-zone-content');
        const head = h('div.csp-zone-head', {contenteditable: 'false'}, label, people, lock);
        const dom = h('section.csp-zone', {}, head, content);
        const draw = current => {
            const {role} = current.attrs;
            const closed = role !== '' && !mine(role);
            label.textContent = current.attrs.label || role;
            people.textContent = role ? holders(role).join(', ') : '';
            lock.hidden = !closed;
            dom.classList.toggle('csp-zone-closed', closed);
            dom.classList.toggle('csp-zone-mine', role !== '' && !closed);
            content.contentEditable = closed ? 'false' : 'inherit';
        };
        if (config.template) {
            head.append(
                button('trash', t('zone_delete'), () => {
                    const current = editor.state.doc.nodeAt(getPos());
                    editor
                        .chain()
                        .deleteRange({from: getPos(), to: getPos() + current.nodeSize})
                        .run();
                })
            );
        }
        draw(node);
        const entry = {
            draw: () => {
                const current = dom.isConnected && editor ? editor.state.doc.nodeAt(getPos()) : null;
                return current ? draw(current) : null;
            }
        };
        zones.add(entry);
        return {
            dom,
            contentDOM: content,
            update: next => next.type.name === 'zone' && (draw(next), true),
            ignoreMutation: change => change.type !== 'selection' && !content.contains(change.target),
            stopEvent: event => head.contains(event.target),
            destroy: () => zones.delete(entry)
        };
    };
    const zones = new Set();

    const insertFormula = async(node = null, position = null) => {
        if (!editor.isEditable) {
            return;
        }
        const {from, to} = editor.state.selection;
        const old = node
            ? {latex: node.attrs.latex, block: node.type.name === 'blockMath'}
            : {latex: editor.state.doc.textBetween(from, to), block: false};
        const found = await askFormula(lib, old, root);
        if (!found) {
            return;
        }
        const range = node ? {from: position, to: position + node.nodeSize} : {from, to};
        editor
            .chain()
            .focus()
            .insertContentAt(range, {type: found.block ? 'blockMath' : 'inlineMath', attrs: {latex: found.latex}})
            .run();
    };

    const insertPicture = async file => {
        const name = await uploadPicture(config, file);
        if (!name) {
            return;
        }
        const alt = h('input.form-control', {id: 'csp-alt', maxlength: 300});
        const sure = await dialog({
            host: root,
            title: t('picture_alt'),
            confirm: t('insert'),
            body: [
                h('img.csp-preview', {src: config.media + name, alt: ''}),
                h('label', {'for': 'csp-alt'}, t('picture_alt_label')),
                alt
            ]
        });
        if (!sure) {
            return;
        }
        editor
            .chain()
            .focus()
            .insertContent({type: 'image', attrs: {file: name, alt: alt.value.trim()}})
            .run();
    };
    const pickPicture = () => {
        const input = h('input', {
            type: 'file',
            accept: 'image/png,image/jpeg,image/gif,image/webp',
            change: () => input.files[0] && insertPicture(input.files[0])
        });
        input.click();
    };
    const askLink = async() => {
        const field = h('input.form-control', {type: 'url', id: 'csp-link', placeholder: 'https://'});
        field.value = editor.getAttributes('link').href || '';
        if (
            !(await dialog({
                host: root,
                title: t('link'),
                confirm: t('apply'),
                body: [h('label', {'for': 'csp-link'}, t('link_label')), field]
            }))
        ) {
            return;
        }
        const chain = editor.chain().focus().extendMarkRange('link');
        const address = field.value.trim();
        if (!address) {
            chain.unsetLink().run();
        } else if (editor.state.selection.empty && !editor.isActive('link')) {
            chain.insertContent({type: 'text', text: address, marks: [{type: 'link', attrs: {href: address}}]}).run();
        } else {
            chain.setLink({href: address}).run();
        }
    };
    const lineBelow = () => {
        // Without a line below it, nobody could write on after a table at the end.
        const {$from} = editor.state.selection;
        for (let depth = $from.depth; depth > 0; depth--) {
            if ($from.node(depth).type.name === 'table') {
                const end = $from.after(depth);
                if (!editor.state.doc.resolve(end).nodeAfter) {
                    editor.commands.insertContentAt(end, {type: 'paragraph'}, {updateSelection: false});
                }
                return;
            }
        }
    };
    const insertTable = () => {
        editor.chain().focus().insertTable({rows: 3, cols: 3, withHeaderRow: true}).run();
        lineBelow();
    };
    const addZone = role =>
        editor
            .chain()
            .focus()
            .insertContentAt(editor.state.doc.content.size, {
                type: 'zone',
                attrs: {label: role, role},
                content: [{type: 'paragraph'}]
            })
            .run();

    const blocks = [
        {icon: 'section', label: t('heading', 1), run: chain => chain.setNode('heading', {level: 1})},
        {icon: 'section', label: t('heading', 2), run: chain => chain.setNode('heading', {level: 2})},
        {icon: 'section', label: t('heading', 3), run: chain => chain.setNode('heading', {level: 3})},
        {icon: 'bullets', label: t('bullets'), run: chain => chain.toggleBulletList()},
        {icon: 'numbers', label: t('numbers'), run: chain => chain.toggleOrderedList()},
        {icon: 'tasks', label: t('tasks'), run: chain => chain.toggleTaskList()},
        {icon: 'quote', label: t('quote'), run: chain => chain.toggleBlockquote()},
        {icon: 'codeblock', label: t('codeblock'), run: chain => chain.toggleCodeBlock()},
        {icon: 'table', label: t('table'), later: insertTable},
        {icon: 'formula', label: t('formula'), later: insertFormula},
        {icon: 'image', label: t('picture'), later: pickPicture}
    ];
    const suggestions = [
        {
            'char': '@',
            pluginKey: new PluginKey('csp-people'),
            items: ({query}) =>
                session
                    .mentionable()
                    .filter(person => person.name.toLowerCase().includes(query.toLowerCase()))
                    .slice(0, 8)
                    .map(person => ({...person, label: person.name})),
            command: ({editor: target, range, props}) => {
                target
                    .chain()
                    .focus()
                    .insertContentAt(range, [
                        {type: 'mention', attrs: {id: String(props.id), label: props.name}},
                        {type: 'text', text: ' '}
                    ])
                    .run();
                session.emit('mention', props.id);
            },
            render: suggestionList(() => t('nobody'))
        },
        {
            'char': '/',
            startOfLine: true,
            pluginKey: new PluginKey('csp-blocks'),
            items: ({query}) => blocks.filter(block => block.label.toLowerCase().includes(query.toLowerCase())),
            command: ({editor: target, range, props}) => {
                const chain = target.chain().focus().deleteRange(range);
                (props.run ? props.run(chain) : chain).run();
                props.later?.();
            },
            render: suggestionList(() => t('nothingfound'))
        }
    ];

    // Tells the editor that a key was dealt with, whatever the action returns.
    const stop = action => event => {
        action(event);
        return true;
    };
    const Shared = lib.core.Extension.create({
        name: 'shared',
        priority: 1000,
        addProseMirrorPlugins: () => [
            ysync.ySyncPlugin(fragment),
            ysync.yCursorPlugin(awareness, {
                cursorBuilder: user =>
                    h(
                        `span.csp-cursor`,
                        {style: `--csp-person: ${user.color}`},
                        '\u2060',
                        h('span.csp-cursor-name', {}, user.name),
                        '\u2060'
                    ),
                selectionBuilder: user => ({style: `background-color: ${user.colorLight}`, 'class': 'csp-selection'})
            }),
            ysync.yUndoPlugin(),
            new Plugin({
                key: marksKey,
                state: {
                    init: () => DecorationSet.empty,
                    apply: (transaction, old, before, after) =>
                        transaction.getMeta(marksKey) || (authors && transaction.docChanged)
                            ? drawMarks(after)
                            : old.map(transaction.mapping, transaction.doc)
                },
                props: {
                    decorations: current => marksKey.getState(current),
                    handleClick: (view, position, event) => {
                        const mark = event.target.closest?.('[data-mark]');
                        if (mark) {
                            onMark(mark.dataset.mark);
                        }
                        return false;
                    },
                    handlePaste: (view, event) => {
                        const file = [...event.clipboardData.files].find(entry => entry.type.startsWith('image/'));
                        const text = event.clipboardData.getData('text/plain');
                        if (file && !text) {
                            insertPicture(file);
                            return true;
                        }
                        session.pasted(text.length, session.copied === text);
                        return false;
                    },
                    handleDrop: (view, event) => {
                        const file = [...(event.dataTransfer?.files || [])].find(entry => entry.type.startsWith('image/'));
                        if (file) {
                            event.preventDefault();
                            insertPicture(file);
                        }
                        return Boolean(file);
                    }
                },
                filterTransaction: transaction => {
                    if (
                        !transaction.docChanged ||
                        transaction.getMeta(ysync.ySyncPluginKey) ||
                        config.facilitates ||
                        !session.info.roles.length
                    ) {
                        return true;
                    }
                    const allowed = isAllowed(transaction, mine);
                    if (!allowed) {
                        toast(t('zone_refused'), 'warning');
                    }
                    return allowed;
                }
            })
        ],
        addKeyboardShortcuts: () => ({
            'Mod-z': stop(({editor: target}) => ysync.undo(target.state)),
            'Mod-y': stop(({editor: target}) => ysync.redo(target.state)),
            'Mod-Shift-z': stop(({editor: target}) => ysync.redo(target.state)),
            'Mod-k': stop(() => askLink())
        })
    });

    const fieldAttributes = {'class': 'csp-text', 'role': 'textbox', 'aria-multiline': 'true', 'aria-label': t('text_label')};
    const more = {config, zoneView, suggestions, onFormula: insertFormula, placeholder: t('placeholder')};
    const parts = [Shared].concat(extensions(lib, more));
    editor = new lib.core.Editor({
        element: host,
        editable: session.info.edit,
        editorProps: {attributes: fieldAttributes},
        extensions: parts
    });
    host.addEventListener('copy', () => {
        session.copied = window.getSelection().toString();
    });

    // Toolbar.
    const does =
        (name, ...values) =>
        () => {
            const chain = editor.chain().focus();
            chain[name](...values).run();
        };
    const items = [];
    const add = (name, label, click, active = null) => {
        const element = button(name, label, click, active ? {'aria-pressed': 'false'} : {});
        items.push({element, active});
        return element;
    };
    const style = h(
        'select.csp-select',
        {
            'aria-label': t('style'),
            'change': () => {
                const level = Number(style.value);
                const chain = editor.chain().focus();
                (level ? chain.setNode('heading', {level}) : chain.setParagraph()).run();
            }
        },
        h('option', {value: 0}, t('paragraph')),
        [1, 2, 3].map(level => h('option', {value: level}, t('heading', level)))
    );
    const insert = h(
        'span.csp-anchor',
        {},
        button(
            'plus',
            t('insert'),
            event =>
                menu(event.currentTarget, [
                    {icon: 'image', label: t('picture'), run: pickPicture},
                    {icon: 'formula', label: t('formula'), run: () => insertFormula()},
                    ...(editor.isActive('table')
                        ? [
                              {label: t('table_row'), icon: 'plus', run: does('addRowAfter')},
                              {label: t('table_column'), icon: 'plus', run: does('addColumnAfter')},
                              {label: t('table_row_delete'), icon: 'trash', run: does('deleteRow')},
                              {label: t('table_column_delete'), icon: 'trash', run: does('deleteColumn')},
                              {label: t('table_delete'), icon: 'trash', run: does('deleteTable')}
                          ]
                        : [{icon: 'table', label: t('table'), run: insertTable}]),
                    {icon: 'codeblock', label: t('codeblock'), run: does('toggleCodeBlock')},
                    {icon: 'close', label: t('line'), run: does('setHorizontalRule')},
                    ...(config.template && config.rolenames.length
                        ? [
                              null,
                              ...config.rolenames.map(role => ({
                                  icon: 'lock',
                                  label: t('zone_add', role),
                                  run: () => addZone(role)
                              }))
                          ]
                        : [])
                ]),
            {'text': true, 'aria-haspopup': 'menu'}
        )
    );
    toolbar.append(
        h('div.csp-tools', {}, style),
        h(
            'div.csp-tools',
            {},
            add('bold', t('bold'), does('toggleBold'), () => editor.isActive('bold')),
            add('italic', t('italic'), does('toggleItalic'), () => editor.isActive('italic')),
            add('underline', t('underline'), does('toggleUnderline'), () => editor.isActive('underline')),
            add('strike', t('strike'), does('toggleStrike'), () => editor.isActive('strike')),
            add('highlight', t('highlight'), does('toggleHighlight'), () => editor.isActive('highlight')),
            add('code', t('code'), does('toggleCode'), () => editor.isActive('code')),
            add('link', t('link'), askLink, () => editor.isActive('link'))
        ),
        h(
            'div.csp-tools',
            {},
            add('bullets', t('bullets'), does('toggleBulletList'), () => editor.isActive('bulletList')),
            add('numbers', t('numbers'), does('toggleOrderedList'), () => editor.isActive('orderedList')),
            add('tasks', t('tasks'), does('toggleTaskList'), () => editor.isActive('taskList')),
            add('quote', t('quote'), does('toggleBlockquote'), () => editor.isActive('blockquote')),
            add(
                'center',
                t('center'),
                () =>
                    editor
                        .chain()
                        .focus()
                        .setTextAlign(editor.isActive({textAlign: 'center'}) ? 'left' : 'center')
                        .run(),
                () => editor.isActive({textAlign: 'center'})
            )
        ),
        h('div.csp-tools', {}, insert),
        h(
            'div.csp-tools',
            {},
            add('undo', t('undo'), () => ysync.undo(editor.state)),
            add('redo', t('redo'), () => ysync.redo(editor.state))
        )
    );
    const refresh = () => {
        items.forEach(({element, active}) => active && element.setAttribute('aria-pressed', String(active())));
        style.value = String([1, 2, 3].find(level => editor.isActive('heading', {level})) || 0);
    };
    editor.on('transaction', () => {
        cancelAnimationFrame(refresh.frame);
        refresh.frame = requestAnimationFrame(refresh);
    });

    const first = () => {
        const box = host.getBoundingClientRect();
        return editor.view.posAtCoords({left: box.left + box.width / 2, top: box.top + 8})?.pos ?? 0;
    };
    const scrollTo = (position, block = 'center') => {
        const size = editor.state.doc.content.size;
        const {node, offset} = editor.view.domAtPos(Math.min(Math.max(0, position), size));
        const target = node.nodeType === 1 ? node.childNodes[offset] || node : node.parentElement;
        (target.nodeType === 1 ? target : target.parentElement).scrollIntoView({block, behavior: 'smooth'});
    };
    return {
        element: host,
        setEditable: value => {
            editor.setEditable(value);
            zones.forEach(zone => zone.draw());
        },
        refresh: () => {
            zones.forEach(zone => zone.draw());
            redraw();
        },
        anchor: () => {
            const {from, to, empty} = editor.state.selection;
            return empty
                ? null
                : {
                      anchor: {from: toRelative(from), to: toRelative(to)},
                      quote: editor.state.doc.textBetween(from, to, ' ').slice(0, 280)
                  };
        },
        needs: t('comment_select'),
        reveal: anchor => {
            const from = anchor.from && toAbsolute(anchor.from);
            if (typeof from === 'number') {
                scrollTo(from);
                return true;
            }
            return false;
        },
        mark: list => {
            marks = list;
            redraw();
        },
        authors: value => {
            authors = value;
            redraw();
        },
        viewport: () => ({at: first()}),
        follow: view => Number.isFinite(view.at) && scrollTo(view.at, 'start'),
        // A place in the text, so that a pointer stays right on a screen of another size.
        placeOf: (x, y) => {
            const position = editor.view.posAtCoords({left: x, top: y})?.pos;
            if (position === undefined) {
                return null;
            }
            const box = editor.view.coordsAtPos(position);
            return {p: position, x: Math.round(x - box.left), y: Math.round(y - box.top)};
        },
        pointOf: place => {
            const box = editor.view.coordsAtPos(Math.min(place.p, editor.state.doc.content.size));
            return {x: box.left + place.x, y: box.top + place.y};
        },
        formats: {
            docx: async() => (await import('mod_collabspace/exporter')).toDocx(editor.getJSON(), config),
            md: async() => (await import('mod_collabspace/exporter')).toMarkdown(editor.getJSON(), config)
        },
        focus: () => editor.commands.focus()
    };
};

/**
 * Starts a view that shows a state of the past.
 *
 * @param {object} place host and config
 * @param {HTMLElement} place.host element for the content
 * @param {object} place.config values of the page
 * @return {Promise<object>} show(doc, colourOf)
 */
export const createViewer = async({host, config}) => {
    const lib = await load('doc', true);
    const {Plugin, PluginKey} = lib.state;
    const key = new PluginKey('csp-replay');
    let decorations = [];
    const Marks = lib.core.Extension.create({
        name: 'marks',
        addProseMirrorPlugins: () => [
            new Plugin({
                key,
                props: {
                    decorations: state => lib.view.DecorationSet.create(state.doc, decorations)
                }
            })
        ]
    });
    const zoneView = ({node}) => {
        const content = h('div.csp-zone-content');
        return {
            dom: h(
                'section.csp-zone',
                {},
                h('div.csp-zone-head', {}, h('span', {}, node.attrs.label || node.attrs.role)),
                content
            ),
            contentDOM: content
        };
    };
    const editor = new lib.core.Editor({
        element: host,
        editable: false,
        editorProps: {attributes: {'class': 'csp-text', 'role': 'document', 'aria-label': t('text_label')}},
        extensions: [Marks, ...extensions(lib, {config, zoneView, editable: false})]
    });
    return {
        show: (doc, colourOf) => {
            const fragment = doc.getXmlFragment('prosemirror');
            const json = lib.ysync.yXmlFragmentToProsemirrorJSON(fragment);
            decorations = [];
            try {
                const node = editor.schema.nodeFromJSON(
                    json.content.length ? json : {type: 'doc', content: [{type: 'paragraph'}]}
                );
                editor.view.dispatch(editor.state.tr.replaceWith(0, editor.state.doc.content.size, node.content));
                decorations = authorMarks(lib, fragment, editor.state.doc, colourOf);
                editor.view.dispatch(editor.state.tr);
            } catch (error) {
                // A state between two steps that belong together. The next one is complete again.
                return;
            }
        }
    };
};
