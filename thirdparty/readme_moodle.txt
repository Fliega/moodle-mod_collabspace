Libraries of mod_collabspace
============================

build/   what the browser loads. Written by the script below, never changed by hand.
src/     list of the packages (package.json, package-lock.json), entry files and the build script.

All names, versions and licences are in build/LICENSES.txt. thirdpartylibs.xml lists the main ones.

Updating
--------

1. Node.js 22 or later is needed.
2. cd thirdparty/src
3. Raise the versions in package.json, then: npm install
   For a build of the present versions: npm ci
4. npm run build
5. Adapt the versions in ../../thirdpartylibs.xml.
6. Run the unit tests and the browser tests. After an update of Yjs also:
   node fixtures.mjs 40 ../../tests/fixtures/yjs.json
   It writes cases with the new version of Yjs, and tests/local/yjs/document_test.php compares the PHP code with them.
7. Raise the version of the plugin, because the browsers keep the files for a long time.

Differences from the original packages
--------------------------------------

- Mermaid is left out of Excalidraw (src/stubs/mermaid.js). It is 2 MB large and not offered in the menu.
- The Chinese handwriting font of Excalidraw (12 MB) is left out, the font of the system is used instead.
- Pyodide comes without its additional packages. pyodide.asm.mjs is stored as .js, because some web servers send .mjs with a
  type that browsers refuse.
- The name "define" is hidden from the packages, so that they do not register with the script loader of Moodle.

No library loads anything from another server.
