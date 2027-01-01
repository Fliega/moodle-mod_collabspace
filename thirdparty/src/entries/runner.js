/**
 * Runs code of students. This file is started as a worker inside of a sandboxed frame without network and without the origin of
 * the site. The page hands over the files of Pyodide, because the frame cannot load them.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadPyodide} from 'pyodide/pyodide.mjs';

const MAXOUTPUT = 100000;
// Chrome starts only classic workers in a sandbox. Pyodide would refuse those, although nothing it needs is missing.
self.importScripts = undefined;
let pyodide = null;
let sent = 0;
const post = (type, data) => self.postMessage({type, ...data});
const print = (stream, text) => {
    if (sent > MAXOUTPUT) {
        return;
    }
    text = String(text);
    sent += text.length + 1;
    post('output', {stream, text: text.slice(0, MAXOUTPUT) + (sent > MAXOUTPUT ? '\n[...]' : '')});
};

const startPython = async(files) => {
    self.fetch = async(url) => {
        const name = String(url && url.url || url).split('/').pop();
        if (!files[name]) {
            throw new TypeError('No network in the code lab');
        }
        return new Response(files[name], {headers: {'Content-Type': name.endsWith('.wasm') ? 'application/wasm' : 'application/zip'}});
    };
    const address = URL.createObjectURL(new Blob([files['pyodide.asm.mjs']], {type: 'text/javascript'}));
    const module = await import(/* @vite-ignore */ address);
    pyodide = await loadPyodide({
        indexURL: 'https://sandbox.invalid/',
        lockFileContents: files['pyodide-lock.json'],
        createPyodideModule: module.default,
        stdout: text => print('out', text),
        stderr: text => print('err', text),
    });
};

const TESTS = `
import ast as _ast, inspect as _inspect, traceback as _tb, types as _types, unittest as _ut
def _cs_run(ns):
    out = []
    for name, thing in list(ns.items()):
        if _inspect.isclass(thing) and issubclass(thing, _ut.TestCase) and thing is not _ut.TestCase:
            for case in _ut.defaultTestLoader.loadTestsFromTestCase(thing):
                res = _ut.TestResult()
                case.run(res)
                bad = res.failures + res.errors
                out.append([name + '.' + case._testMethodName, not bad, bad[0][1] if bad else ''])
        elif name.startswith('test_') and isinstance(thing, _types.FunctionType) and not _inspect.signature(thing).parameters:
            try:
                thing()
                out.append([name, True, ''])
            except BaseException:
                out.append([name, False, _tb.format_exc(limit=-1)])
    return out
`;

// Python keeps imported files in memory. Without this, tests would run against the program as it was before the last change.
const FRESH = `
import importlib as _il, os as _os, shutil as _sh, sys as _sys
_sys.dont_write_bytecode = True
_home = '/home/pyodide/'
for _name, _module in list(_sys.modules.items()):
    if str(getattr(_module, '__file__', None) or '').startswith(_home):
        del _sys.modules[_name]
for _name in _old.to_py():
    if _os.path.isfile(_home + _name):
        _os.remove(_home + _name)
_sh.rmtree(_home + '__pycache__', ignore_errors=True)
_il.invalidate_caches()
`;
let placed = [];

const cleanTrace = message => String(message).split('\n').filter(line => !/_pyodide|pyodide\.asm|<exec>.*_cs_/.test(line)).join('\n');

const runPython = async(job) => {
    pyodide.setStdin({stdin: (() => {
        const lines = (job.input || '').split('\n');
        return () => lines.length ? lines.shift() : null;
    })()});
    const old = pyodide.runPython('{}');
    old.set('_old', placed);
    pyodide.runPython(FRESH, {globals: old});
    old.destroy();
    placed = Object.keys(job.files);
    Object.entries(job.files).forEach(([name, text]) => pyodide.FS.writeFile('/home/pyodide/' + name, text));
    const names = pyodide.runPython(`{'__name__': '${job.tests ? '__tests__' : '__main__'}'}`);
    await pyodide.runPythonAsync(job.files[job.main], {globals: names, filename: job.main});
    if (job.tests) {
        pyodide.runPython(TESTS, {globals: names});
        const result = pyodide.runPython('_cs_run(dict(globals()))', {globals: names});
        post('tests', {results: result.toJs()});
    }
};

const show = value => {
    if (typeof value === 'string') {
        return value;
    }
    try {
        return value instanceof Error ? String(value) : JSON.stringify(value) ?? String(value);
    } catch (error) {
        return String(value);
    }
};

const runJavascript = async(job) => {
    const log = stream => (...values) => print(stream, values.map(show).join(' '));
    const fake = {log: log('out'), info: log('out'), debug: log('out'), table: log('out'), warn: log('err'), error: log('err')};
    const lines = (job.input || '').split('\n');
    const tests = [];
    const AsyncFunction = Object.getPrototypeOf(async() => 0).constructor;
    const code = new AsyncFunction('console', 'prompt', 'test', 'assert', job.files[job.main]);
    await code(fake, () => lines.length ? lines.shift() : null, (name, check) => tests.push([name, check]), (ok, text) => {
        if (!ok) {
            throw new Error(text || 'Assertion failed');
        }
    });
    if (job.tests) {
        const results = [];
        for (const [name, check] of tests) {
            try {
                await check();
                results.push([String(name), true, '']);
            } catch (error) {
                results.push([String(name), false, String(error)]);
            }
        }
        post('tests', {results});
    }
};

self.onmessage = async({data: job}) => {
    sent = 0;
    const started = performance.now();
    try {
        if (job.language === 'python') {
            if (!pyodide) {
                await startPython(job.runtime);
                post('ready', {});
            }
            await runPython(job);
        } else {
            await runJavascript(job);
        }
        post('done', {ok: true, ms: Math.round(performance.now() - started)});
    } catch (error) {
        print('err', cleanTrace(error && error.message || error));
        post('done', {ok: false, ms: Math.round(performance.now() - started)});
    }
};
