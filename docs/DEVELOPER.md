# Developer guide

CollabSpace keeps one shared document for each group and shows it as text, drawing or source files. This guide is for people who
change the plugin. How it is used is described in the [guide](GUIDE.md).

## The idea in one paragraph

The shared document is a [Yjs](https://github.com/yjs/yjs) document. Yjs merges changes of several people without a central copy,
as long as everybody gets all of them. Usually a Node.js server does this work. Here Moodle does it: the package `classes/local/yjs`
reads, checks, merges and writes the binary format of Yjs in PHP. So the server knows what is in a workspace, who wrote it, and can
refuse a change.

## Words used in the code

| Word | Meaning |
| --- | --- |
| space | One activity with its settings (`local\space`, table `collabspace`) |
| room | One workspace of a group or a person (`local\room`, table `collabspace_rooms`) |
| phase | 0 template, 1 alone, 2 group. An activity without two phases is always in phase 2. |
| client | Number that Yjs gives to one open page. It belongs to one user for ever (`collabspace_clients`). |
| step, delta | One saved change (`collabspace_deltas`), numbered in each room |
| zone | Section of a document that belongs to a role |

## Folders

| Path | Content |
| --- | --- |
| `*.php` in the root | Thin pages. All start with `output\page`, which does login, rights and title. |
| `classes/local` | Rules of the plugin. `access` answers every question about rights. |
| `classes/local/yjs` | Yjs in PHP. Knows nothing of Moodle or of workspaces. |
| `classes/external` | Web services, all built on `base::enter()` |
| `classes/analytics` | Who has written what, and next to whom |
| `amd/src` | Page scripts: `workspace` (frame), `sync` (exchange), `rtc` (direct connections), `store` (offline), `mode_doc`, `mode_board`, `mode_code`, `panels`, `replay`, `overview` |
| `thirdparty` | Bundled editors, see `thirdparty/readme_moodle.txt` |

## The way of a change

```mermaid
sequenceDiagram
    participant A as Browser of Ann
    participant M as Moodle
    participant B as Browser of Ben
    A->>A: store.js keeps the change
    A-->>B: direct connection, if there is one
    A->>M: mod_collabspace_sync (update, last known step)
    M->>M: sync::push checks, saves, counts
    M->>A: saved
    B->>M: mod_collabspace_sync (last known step)
    M->>B: new steps, people, state of the room
```

1. A mode changes the Yjs document. `sync.js` collects the updates for a short time and writes them to IndexedDB.
2. `external\sync` calls `sync::push()`. Under a lock it reads the update and answers with one of three words:
   - `missing`: the change builds on something the server does not have. Nothing is saved. The answer names the gap, and the browser
     sends more.
   - `refused`: closed, handed in, a foreign section, a foreign client number, or an unknown root. The page stops and says so.
   - `saved`: appended as a step.
3. `process::record()` counts characters and neighbours for each person and minute.
4. After 150 steps the room is folded: `baseyjsstate` gets the merged state. The steps stay for the replay.
5. `sync::pull()` returns the steps after the number the browser knows, or the merged state if that is shorter.

The browser never decides who somebody is. Shares, replay and colours come from `collabspace_clients`.

**Relay.** If Ann closes her page before the server has her last change, but Ben got it directly, Ben's next change is `missing`.
After three attempts his browser sends both together with `relay`. The server saves it and notes in `relayed` that somebody else has
handed it in.

**Order matters** in `sync::push()`: the room is read again after the lock was taken, because somebody may have saved, handed in or
closed it while the request waited.

## Names inside of the shared document

| Root | Type | Content |
| --- | --- | --- |
| `prosemirror` | XML | Text of a document |
| `elements` | Map | Shape by id, as Excalidraw stores it |
| `files` | Map | Code lab: id to name, language and order. Whiteboard: pictures. |
| `codetext:<id>` | Text | Source code of one file |
| `comments` | Map | Comments with relative positions |

Other roots are refused (`sync::ROOTS`). These names are in the database of every site and must not change.

## Direct connections

`rtc.js` connects up to eight browsers. Offers and answers travel as messages in the presence cache (`local\presence`), so there is
no signalling server. An update from another browser is only applied if all its parts carry the client number of that browser and the
person may edit. In rooms with roles, the content is not taken at all: the message only says "ask Moodle now", because only the server
can check sections.

## Tables

| Table | Rows |
| --- | --- |
| `collabspace` | Activities |
| `collabspace_rooms` | Workspaces with the merged state and a preview |
| `collabspace_deltas` | Steps |
| `collabspace_clients` | Client number to user |
| `collabspace_forensics` | Work for each person and minute |
| `collabspace_versions` | Named versions |
| `collabspace_cards` | Questions of the tutor |
| `collabspace_feedback` | Comments of graders |
| `collabspace_grades` | Grades |
| `collabspace_receipts` | Handed in work with checksum |

## Web services

| Name | Purpose |
| --- | --- |
| `mod_collabspace_sync` | Sends own changes, returns all others, who is present and the state of the room |
| `mod_collabspace_history` | Steps for the replay |
| `mod_collabspace_overview` | Class view |
| `mod_collabspace_room_action` | Versions, roles, spotlight, start of the group phase, opening again, mentions |
| `mod_collabspace_upload_media` | Saves a picture |
| `mod_collabspace_save_feedback` | Comment of a grader |
| `mod_collabspace_export_assign` | Hands in |
| `mod_collabspace_ask_tutor` | Asks the tutor |

## Who changes which state

| State | Changed by |
| --- | --- |
| `collabspace.phase` | `space::start_group_phase()`, called by the class view or the task `run_schedule`. Only from 1 to 2, or back by a course reset. |
| `collabspace_rooms.frozen` | `submission::hand_in()` sets it, `submission::reopen()` clears it |
| `collabspace.spotlightroomid` | `actions`, by a teacher |

## Code lab

`runner.js` creates a frame with `sandbox="allow-scripts"`, so it has an origin of its own and no cookies. The program runs in a
worker inside of the frame. The page hands over the files of Pyodide, because the frame itself has no network. A worker that does
not end after 30 seconds is stopped.

## Typical changes

- **New button in the text editor:** toolbar in `mode_doc.js`. A new kind of block also needs a line in `render.php` (server side
  HTML), in `exporter.js` (Markdown and Word), and a unit test in `render_test.php`. Without it the block is missing in PDF, preview
  and search.
- **New template:** `local\presets` and its strings.
- **New action on a workspace:** `local\actions` with the right it needs. The web service passes it on.
- **New rule about who may do what:** `local\access`, never in a page.
- **Texts in scripts:** strings with the prefix `ui_` are sent to the page and read with `t('name')`.

## Building and testing

Scripts are built with Grunt from the Moodle folder: `npx grunt amd --root=mod/collabspace`. The editors have a build of their own.
Commands and cases for tests are in the [test plan](TEST_PLAN.md).

## Traps

- PHP strings are bytes, Yjs counts UTF-16 units. An emoji has the length 2. Use the methods of `item`, never `strlen()`.
- Two updates cannot be merged by appending them. Yjs expects the parts of each client in order of their clock.
- `undefined` and `null` are different values in Yjs. `yjs\undefined` keeps them apart.
- Excalidraw reports a change also when shapes of others arrive. `mode_board.js` remembers version and nonce of each shape and
  writes only those that differ, otherwise two open pages would answer each other without end.
- `session\manager::write_close()` stands directly before the request to the AI provider. Earlier, Moodle still writes to the
  session.
- A workspace inside of another page (`embed=1`) is always read-only.
- Presence is only in the cache. A purge of the caches makes everybody disappear for two seconds.
