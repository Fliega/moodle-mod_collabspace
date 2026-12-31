/**
 * Makes documents with random edits of several people, to compare the PHP code with Yjs. Usage: node fixtures.mjs <number>
 * <file>; node fixtures.mjs check <file with results of PHP>
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Y from 'yjs';
import {readFileSync, writeFileSync} from 'node:fs';

let seed = 1;
const random = max => {
    seed = (seed * 1103515245 + 12345) % 2147483648;
    return Math.floor(seed / 2147483648 * max);
};
const WORDS = ['a', 'word ', 'Zürich ', '日本', '😀', 'x\n', '𝒳y', 'longer text without end '];
const plain = value => value instanceof Y.AbstractType ? shape(value) : value === undefined ? null : value;
const shape = type => {
    if (type instanceof Y.XmlElement) {
        return {name: type.nodeName, attributes: sorted(type.getAttributes()), children: type.toArray().map(shape)};
    }
    if (type instanceof Y.XmlFragment) {
        return type.toArray().map(shape);
    }
    if (type instanceof Y.Text) {
        return type.toDelta().map(part => typeof part.insert === 'string' ? part.insert : '').join('');
    }
    if (type instanceof Y.Map) {
        return sorted(Object.fromEntries([...type.entries()].map(([key, value]) => [key, plain(value)])));
    }
    return type.toArray().map(plain);
};
const sorted = object => Object.fromEntries(Object.entries(object).sort(([a], [b]) => a < b ? -1 : 1));
const content = doc => ({text: shape(doc.getText('text')), map: shape(doc.getMap('map')), xml: shape(doc.getXmlFragment('xml')),
    list: shape(doc.getArray('list'))});

const edit = doc => {
    const text = doc.getText('text');
    const map = doc.getMap('map');
    const xml = doc.getXmlFragment('xml');
    const list = doc.getArray('list');
    const cut = type => {
        if (type.length) {
            const start = random(type.length);
            type.delete(start, Math.min(1 + random(4), type.length - start));
        }
    };
    [
        () => text.insert(random(text.length + 1), WORDS[random(8)]),
        () => text.insert(random(text.length + 1), WORDS[random(8)]),
        () => cut(text),
        () => text.length && text.format(random(text.length), 1, {bold: random(2) ? true : null}),
        () => map.set('k' + random(4), [random(1e6), -random(100), 1.5, null, true, 'é', {a: [1, {b: 2}]}, random(1e6) * 1e6][random(8)]),
        () => map.delete('k' + random(4)),
        () => map.set('n' + random(2), new Y.Map([['inner', random(9)]])),
        () => {
            const node = new Y.XmlElement(random(2) ? 'paragraph' : 'heading');
            node.setAttribute('level', random(4));
            node.insert(0, [new Y.XmlText(WORDS[random(8)])]);
            xml.insert(random(xml.length + 1), [node]);
        },
        () => {
            const node = xml.length && xml.get(random(xml.length));
            if (node && node.length) {
                const inner = node.get(0);
                random(2) ? inner.insert(random(inner.length + 1), WORDS[random(8)]) : cut(inner);
                node.setAttribute('level', random(4));
            }
        },
        () => cut(xml),
        () => list.insert(random(list.length + 1), [random(100), {x: random(5)}, 'z']),
        () => cut(list),
    ][random(12)]();
};

if (process.argv[2] === 'check') {
    let bad = 0;
    const cases = JSON.parse(readFileSync(process.argv[3]));
    for (const one of cases) {
        const doc = new Y.Doc();
        Y.applyUpdate(doc, Buffer.from(one.state, 'base64'));
        const want = JSON.stringify(one.content);
        if (JSON.stringify(content(doc)) !== want || doc.store.pendingStructs) {
            bad++;
        }
        // Later edits on the written state have to work too.
        edit(doc);
    }
    console.log(`${cases.length} states read by Yjs, ${bad} differ`);
    process.exit(bad ? 1 : 0);
}

const cases = [];
for (let number = 0; number < Number(process.argv[2]); number++) {
    seed = number + 1;
    const people = Array.from({length: 2 + random(3)}, (_, index) => {
        const doc = new Y.Doc();
        doc.clientID = 1000 * (index + 1) + random(900);
        return doc;
    });
    const updates = [];
    people.forEach(doc => doc.on('update', (update, origin) => origin !== 'sync' && updates.push(update)));
    for (let step = 0; step < 20 + random(60); step++) {
        const doc = people[random(people.length)];
        doc.transact(() => edit(doc));
        if (!random(4)) {
            const other = people[random(people.length)];
            Y.applyUpdate(other, Y.encodeStateAsUpdate(doc, Y.encodeStateVector(other)), 'sync');
        }
    }
    const all = new Y.Doc();
    updates.forEach(update => Y.applyUpdate(all, update));
    // Some updates arrive in the wrong order.
    for (let i = updates.length - 1; i > 0 && number % 2; i--) {
        const j = random(i + 1);
        [updates[i], updates[j]] = [updates[j], updates[i]];
    }
    cases.push({updates: updates.map(update => Buffer.from(update).toString('base64')), content: content(all),
        state: Buffer.from(Y.encodeStateAsUpdate(all)).toString('base64')});
}
writeFileSync(process.argv[3], JSON.stringify(cases));
