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
 * Markdown and Word files from the text editor.
 *
 * @module     mod_collabspace/exporter
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {download, load} from 'mod_collabspace/lib';

/**
 * Text of a node with its formats as Markdown.
 *
 * @param {object} node text or inline node
 * @return {string}
 */
const inlineMarkdown = node => {
    switch (node.type) {
        case 'hardBreak':
            return '  \n';
        case 'inlineMath':
            return `$${node.attrs.latex}$`;
        case 'mention':
            return '@' + node.attrs.label;
        case 'text':
            break;
        default:
            return '';
    }
    const marks = (node.marks || []).map(mark => mark.type);
    if (marks.includes('code')) {
        return '`' + node.text.replaceAll('`', '') + '`';
    }
    let text = node.text.replace(/([\\`*_[\]<>#|])/g, '\\$1');
    const around = {bold: '**', italic: '*', strike: '~~', highlight: '=='};
    marks
        .filter(mark => around[mark])
        .forEach(mark => {
            text = text.replace(/^(\s*)(.*?)(\s*)$/s, `$1${around[mark]}$2${around[mark]}$3`);
        });
    const link = (node.marks || []).find(mark => mark.type === 'link');
    return link ? `[${text}](${link.attrs.href})` : text;
};

/**
 * Block as Markdown.
 *
 * @param {object} node the block
 * @param {object} config values of the page
 * @return {string}
 */
const blockMarkdown = (node, config) => {
    const inline = () => (node.content || []).map(inlineMarkdown).join('');
    const inside = (separator = '\n\n') => (node.content || []).map(child => blockMarkdown(child, config)).join(separator);
    const list = sign =>
        (node.content || [])
            .map((item, i) => {
                const start = sign(item, i);
                return start + blockMarkdown(item, config).replace(/\n/g, '\n' + ' '.repeat(Math.min(4, start.length)));
            })
            .join('\n');
    switch (node.type) {
        case 'heading':
            return '#'.repeat(node.attrs.level) + ' ' + inline();
        case 'paragraph':
            return inline();
        case 'bulletList':
            return list(() => '- ');
        case 'orderedList':
            return list((item, i) => `${i + 1}. `);
        case 'taskList':
            return list(item => (item.attrs.checked ? '- [x] ' : '- [ ] '));
        case 'blockquote':
            return inside().replace(/^/gm, '> ');
        case 'codeBlock':
            return '```\n' + (node.content || []).map(child => child.text).join('') + '\n```';
        case 'horizontalRule':
            return '---';
        case 'blockMath':
            return `$$\n${node.attrs.latex}\n$$`;
        case 'image':
            return `![${node.attrs.alt}](${config.media}${node.attrs.file})`;
        case 'table': {
            const rows = (node.content || []).map(
                row => '| ' + (row.content || []).map(cell => blockMarkdown(cell, config).replace(/\n+/g, ' ')).join(' | ') + ' |'
            );
            const columns = (node.content?.[0]?.content || []).length;
            return [rows[0], '|' + ' --- |'.repeat(columns), ...rows.slice(1)].join('\n');
        }
        case 'zone':
            return `## ${node.attrs.label || node.attrs.role}\n\n` + inside();
        default:
            return inside();
    }
};

/**
 * Downloads the text as Markdown.
 *
 * @param {object} doc content of the editor
 * @param {object} config values of the page
 */
export const toMarkdown = (doc, config) => {
    download(new Blob([blockMarkdown(doc, config) + '\n'], {type: 'text/markdown'}), `${config.name}.md`);
};

/**
 * Downloads the text as a Word file.
 *
 * @param {object} doc content of the editor
 * @param {object} config values of the page
 */
export const toDocx = async(doc, config) => {
    const docx = await load('docx');
    const pictures = new Map();
    const collect = node => {
        if (node.type === 'image' && node.attrs.file) {
            pictures.set(node.attrs.file, null);
        }
        (node.content || []).forEach(collect);
    };
    collect(doc);
    await Promise.all(
        [...pictures.keys()].map(async name => {
            try {
                const blob = await (await fetch(config.media + name)).blob();
                const size = await createImageBitmap(blob);
                const scale = Math.min(1, 600 / size.width);
                const canvas = document.createElement('canvas');
                [canvas.width, canvas.height] = [size.width, size.height];
                canvas.getContext('2d').drawImage(size, 0, 0);
                // Word does not know every kind of picture, but always PNG.
                const png = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                pictures.set(name, {
                    data: await png.arrayBuffer(),
                    width: Math.round(size.width * scale),
                    height: Math.round(size.height * scale)
                });
            } catch (error) {
                pictures.delete(name);
            }
        })
    );
    const plainText = ({type, attrs, text}) => ({inlineMath: attrs?.latex, mention: '@' + attrs?.label})[type] || text || '';
    const run = node => {
        const marks = Object.fromEntries((node.marks || []).map(mark => [mark.type, mark.attrs || true]));
        const text = plainText(node);
        const part = new docx.TextRun({
            text,
            bold: Boolean(marks.bold),
            italics: Boolean(marks.italic) || node.type === 'inlineMath',
            underline: marks.underline ? {} : undefined,
            strike: Boolean(marks.strike),
            subScript: Boolean(marks.subscript),
            superScript: Boolean(marks.superscript),
            highlight: marks.highlight ? 'yellow' : undefined,
            font: marks.code ? 'Courier New' : undefined,
            break: node.type === 'hardBreak' ? 1 : undefined,
            style: marks.link ? 'Hyperlink' : undefined
        });
        return marks.link ? new docx.ExternalHyperlink({children: [part], link: marks.link.href}) : part;
    };
    const paragraph = (node, more = {}) =>
        new docx.Paragraph({
            children: (node.content || []).map(run),
            alignment: {center: 'center', right: 'right', justify: 'both'}[node.attrs?.textAlign],
            ...more
        });
    const blocks = (node, more = {}, level = 0) => {
        const children = (values = more, depth = level) => (node.content || []).flatMap(child => blocks(child, values, depth));
        switch (node.type) {
            case 'heading':
                return [paragraph(node, {...more, heading: `Heading${node.attrs.level}`})];
            case 'paragraph':
                return [paragraph(node, more)];
            case 'bulletList':
                return children({bullet: {level: Math.min(level, 8)}}, level + 1);
            case 'orderedList':
                return children({numbering: {reference: 'numbers', level: Math.min(level, 8)}}, level + 1);
            case 'taskItem': {
                const [first, ...rest] = node.content || [];
                const box = {type: 'text', text: node.attrs.checked ? '\u2611 ' : '\u2610 '};
                return [
                    paragraph({...first, content: [box, ...(first?.content || [])]}, {indent: {left: 360 * (level + 1)}}),
                    ...rest.flatMap(child => blocks(child, {}, level + 1))
                ];
            }
            case 'blockquote':
                return children({...more, indent: {left: 720}});
            case 'codeBlock':
                return (node.content || [])
                    .map(child => child.text)
                    .join('')
                    .split('\n')
                    .map(
                        line =>
                            new docx.Paragraph({
                                children: [new docx.TextRun({text: line, font: 'Courier New', size: 18})],
                                spacing: {after: 0}
                            })
                    );
            case 'horizontalRule':
                return [new docx.Paragraph({thematicBreak: true})];
            case 'blockMath':
                return [
                    new docx.Paragraph({
                        alignment: 'center',
                        children: [new docx.TextRun({text: node.attrs.latex, italics: true})]
                    })
                ];
            case 'image': {
                const picture = pictures.get(node.attrs.file);
                return picture
                    ? [
                          new docx.Paragraph({
                              children: [
                                  new docx.ImageRun({
                                      type: 'png',
                                      data: picture.data,
                                      transformation: {width: picture.width, height: picture.height},
                                      altText: {name: 'Picture', title: '', description: node.attrs.alt || ''}
                                  })
                              ]
                          })
                      ]
                    : [];
            }
            case 'table':
                return [
                    new docx.Table({
                        width: {size: 100, type: 'pct'},
                        rows: (node.content || []).map(
                            row =>
                                new docx.TableRow({
                                    children: (row.content || []).map(
                                        cell =>
                                            new docx.TableCell({
                                                children: (cell.content || []).flatMap(child => blocks(child)),
                                                columnSpan: cell.attrs?.colspan || 1,
                                                rowSpan: cell.attrs?.rowspan || 1
                                            })
                                    )
                                })
                        )
                    }),
                    new docx.Paragraph({})
                ];
            case 'zone':
                return [new docx.Paragraph({text: node.attrs.label || node.attrs.role, heading: 'Heading2'}), ...children()];
            default:
                return children();
        }
    };
    const levels = Array.from({length: 9}, (none, level) => ({
        level,
        format: 'decimal',
        text: `%${level + 1}.`,
        alignment: 'left',
        style: {paragraph: {indent: {left: 720 * (level + 1), hanging: 360}}}
    }));
    const file = new docx.Document({
        title: config.name,
        creator: '',
        numbering: {config: [{reference: 'numbers', levels}]},
        sections: [{children: blocks(doc)}]
    });
    download(await docx.Packer.toBlob(file), `${config.name}.docx`);
};
