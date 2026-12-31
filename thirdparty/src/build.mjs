/**
 * Bundles the libraries into ../build. Usage: npm ci && npm run build
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {build} from 'esbuild';
import {cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync} from 'node:fs';

const out = '../build';
rmSync(out, {recursive: true, force: true});
const common = {bundle: true, minify: true, target: ['es2022'], legalComments: 'none', charset: 'utf8', conditions: ['production', 'module'], logLevel: 'warning',
    define: {'process.env.NODE_ENV': '"production"', 'process.env.IS_PREACT': '"false"',
        // Else some packages register themselves with the script loader of Moodle.
        'define': 'undefined'}};
await build({...common, entryPoints: ['core', 'doc', 'board', 'code', 'docx'].map(name => `entries/${name}.js`), outdir: out,
    format: 'esm', splitting: true, chunkNames: 'chunks/[name]-[hash]', assetNames: 'fonts/[name]-[hash]',
    loader: {'.woff2': 'file', '.woff': 'empty', '.ttf': 'empty'},
    alias: {'@excalidraw/mermaid-to-excalidraw': './stubs/mermaid.js'}});
await build({...common, entryPoints: ['entries/runner.js'], outdir: out, format: 'iife', platform: 'browser',
    external: ['node:*', 'ws']});

// Fonts of the whiteboard, without the 12 MB of the Chinese handwriting font (the system font is used there).
const fonts = 'node_modules/@excalidraw/excalidraw/dist/prod/fonts';
for (const name of readdirSync(fonts)) {
    if (name !== 'Xiaolai') {
        cpSync(`${fonts}/${name}`, `${out}/fonts/${name}`, {recursive: true});
    }
}
mkdirSync(`${out}/pyodide`, {recursive: true});
for (const name of ['pyodide.asm.mjs', 'pyodide.asm.wasm', 'python_stdlib.zip']) {
    // The name .js, because some web servers send .mjs with a wrong type.
    cpSync(`node_modules/pyodide/${name}`, `${out}/pyodide/${name.replace('.mjs', '.js')}`);
}
const lock = JSON.parse(readFileSync('node_modules/pyodide/pyodide-lock.json'));
writeFileSync(`${out}/pyodide/pyodide-lock.json`, JSON.stringify({info: lock.info, packages: {}}));

// Licences of everything that is inside of the bundles.
const used = new Set();
const visit = (name) => {
    const file = `node_modules/${name}/package.json`;
    if (used.has(name) || !existsSync(file)) {
        return;
    }
    used.add(name);
    Object.keys(JSON.parse(readFileSync(file)).dependencies || {}).forEach(visit);
};
const own = JSON.parse(readFileSync('package.json'));
Object.keys(own.dependencies).filter(name => name !== 'esbuild').forEach(visit);
const rows = [...used].sort().map(name => {
    const data = JSON.parse(readFileSync(`node_modules/${name}/package.json`));
    return `${name} ${data.version} (${typeof data.license === 'string' ? data.license : data.license?.type || 'see package'})`;
});
writeFileSync(`${out}/LICENSES.txt`, 'Packages used to build these files, with version and licence:\n\n' + rows.join('\n') + '\n');
