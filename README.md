# CollabSpace for Moodle

A Moodle activity in which a group writes, draws or programs together at the same time. Each group gets a workspace of its own:
a document, a whiteboard or a code lab. Teachers see all groups at a glance, can replay how the work came about, and grade it.

[![CI](https://github.com/Fliega/moodle-mod_collabspace/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_collabspace/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_collabspace?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_collabspace/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Guide](docs/GUIDE.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Lab report of a group with one section for each role](docs/screenshots/document.png)

No further server is needed. All changes go through Moodle and are stored in its database, and all libraries come with the plugin.

## Features

### Learners

- **Document:** headings, tables, checklists, pictures and formulas. Type `/` for blocks and `@` to mention somebody.
- **Whiteboard:** shapes, arrows, handwriting and pictures. *As text* lists all texts and connections of the board.
- **Code lab:** Python, JavaScript and web pages run in the browser, also with unit tests. SQL and LaTeX can be written.
- Cursors with names, comments on a passage, undo that only takes back the own changes
- Work goes on without a connection. Changes are kept in the browser and sent when it is back.
- *Show who wrote what*, named versions, and downloads as PDF, Word, web page, Markdown, PNG, SVG or source file
- Push-to-talk while working in the same workspace

### Teachers

- **Roles:** each section of a document belongs to a role. Others can read and comment on it, but not change it.
- **Two phases:** everybody works alone first. Then the drafts stand side by side in the workspace of the group.
- **Class view:** a preview of all groups, who is present, and which groups have not changed anything for a while
- **Spotlight:** show the workspace of one group to everybody, with a laser pointer
- **Replay:** how the work came about, step by step, with the author of each step
- **Contributions:** share of each person, who worked next to whom, work over time, and large insertions
- **Grading** with points, scale, rubric or marking guide, for one person or the whole group, with comments on a passage
- **Handing in** with a receipt and a checksum, and on request as PDF into an assignment
- **Templates:** lab report, paper review, system diagram, mind map, pair programming, or your own
- **Tutor:** a question from the AI provider of your Moodle that helps the group on. Off by default.

### Administrators

- Direct connections between browsers can be switched off. Without them everything goes through Moodle.
- No, a public or an own connection server (STUN/TURN), see [Direct connections](#direct-connections)
- Limits for the size of a workspace, for the history and for questions to the tutor

## Screenshots

| Whiteboard | Code lab |
| --- | --- |
| ![System diagram with the cursor of another person](docs/screenshots/whiteboard.png) | ![Python function of two people with passed unit tests](docs/screenshots/code.png) |

| Class view | Replay |
| --- | --- |
| ![Previews of the groups with the work of each person](docs/screenshots/class-view.png) | ![History of a lab report in the colours of the authors](docs/screenshots/replay.png) |

<img src="docs/screenshots/phone.png" alt="Lab report on a phone in dark mode" width="270">

## Compatibility

| | |
| --- | --- |
| Component | `mod_collabspace` |
| Install path | `mod/collabspace` (`public/mod/collabspace` in Moodle 5.1 and later) |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Browsers | Current versions of Chrome, Edge, Firefox and Safari |
| Release | 1.0.1 (stable) |

## Quality

Figures of version 1.0.1. The trials were made with 1.0.0, which has the same code.

| What | How much |
| --- | --- |
| Unit tests | 119 tests with 905 checks, on Moodle 4.5 and 5.3, each on PostgreSQL 17, MariaDB 11.8 and MySQL 8.4 |
| Browser tests | 7 scenarios with 116 steps in Chrome, on Moodle 4.5 and 5.3, with accessibility checks (axe) |
| Merging of changes | 6,000 random documents of several authors, same result in PHP and in Yjs |
| Whiteboard with 200 people | 200 learners in one workspace, 20 of them drawing: no failed request, answers after 72 ms (median) and 0.53 s (95 percent) |
| 50 groups at the same moment | 200 learners, 100 of them writing: no failed request and nothing lost, answers after 0.5 s (median) and 1.0 s (95 percent) with six PHP processes |
| Failures | Server answers with 503 or not at all, ended session, no network: text kept and saved afterwards |
| Real use | Whole workflow of learners and teachers on Moodle 5.3 in Chrome and 4.5 in Firefox, also with a deleted author |
| Appearance | Pages looked at from 390 to 1920 pixels wide, light and dark mode |
| Tutor | Tried with one local model (qwen2.5:7b through Ollama) |

Not tested: Safari, iPhones and iPads, screen readers with real users, voice across different networks, and TURN servers. The
figures do not replace a trial on your own site. How to repeat the tests is described in the [test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_collabspace/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to the install path above.
2. Open *Site administration > Notifications* and complete the installation.
3. Add a CollabSpace to a course. The settings of the site can stay as they are.

The ZIP file has about 10 MB, most of it Python for the browser. Groups are the groups of the course; without group mode, all
learners share one workspace.

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Allow direct connections | On | Changes and cursors reach the others without delay |
| Connection server | None | Needed for direct connections between different networks |
| Voice | On | Push-to-talk, can also be switched off in each activity |
| Seconds between two requests | 2 | How often a page asks Moodle for news |
| Python in the code lab | On | The first run in a browser loads about 11 MB from your site |
| Size of a workspace | 25 MB | Changes in one workspace, without pictures |
| Keep the history for | 0 (keep) | Days after which the steps of the replay are merged |
| Questions of the tutor | 10 | For one workspace within 24 hours |

### Direct connections

Every change is checked and stored by Moodle. Direct connections (WebRTC) only make the exchange faster and carry the voice.
With the setting *None*, they work inside of the same network. For other networks, choose `stun.cloudflare.com`,
`stun.l.google.com` or an own server.

> [!NOTE]
> A STUN server learns the network addresses of the people, but nothing of the content. People in the same workspace can learn the
> address of each other. If this is not wanted, switch direct connections off.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/collabspace:view` | Student, teachers, manager | See the activity |
| `mod/collabspace:edit` | Student, teachers, manager | Work in the own workspace |
| `mod/collabspace:facilitate` | Teachers, manager | Class view, roles, spotlight, opening again, work in all workspaces |
| `mod/collabspace:replay` | Teachers, manager | Replay and contributions |
| `mod/collabspace:grade` | Teachers, manager | Grade and comment |
| `mod/collabspace:addinstance` | Editing teacher, manager | Add the activity |

## Security and privacy

- With separate groups, learners see neither the work nor the names of other groups. An exception is the spotlight, which a teacher
  switches on: the work is shown, the names of the authors are not.
- The server checks each change: who sent it, whether the workspace is open, and whether the section belongs to the role.
- Code of learners runs in a frame without network and without access to the page or to the account.
- The replay and the contributions show how each person worked. Tell learners about it before the activity starts.
- A large insertion is a reason to ask, not a proof of copying.
- Work, comments, contributions and grades are part of privacy exports. After a deletion, the common work stays without the name.
- The tutor sends the text of the workspace to the AI provider that the administrator has chosen, without names of the authors.
  Names that learners write into the text are sent along.

## Backup and restore

Backups contain the settings, the template and, with user data, all workspaces with history, comments, grades and receipts. The
link to an assignment is kept if the assignment is part of the backup.

## Accessibility

The plugin is developed against WCAG 2.2 AA. Text editor, code lab and all pages can be used with the keyboard, and *Escape*
followed by *Tab* leaves the code editor. Drawing on the whiteboard needs a pointer; *As text* gives its content. Automated checks
with axe cover the main pages. They do not replace a review by people who use assistive technology.

## Known limitations

- Direct connections are limited to eight for each browser. In larger rooms the others get changes through Moodle, after a few
  seconds.
- Voice needs a direct connection and a site with HTTPS.
- Formulas stand as LaTeX source in the PDF file.
- Python has its standard library only, no NumPy or other packages. A program is stopped after 30 seconds.
- The kind of workspace cannot be changed after somebody has opened the activity.
- The Moodle App opens the activity in the browser.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md), [developer guide](docs/DEVELOPER.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3](LICENSE) or later. Use at your
own risk.

Yjs, TipTap, Excalidraw, CodeMirror, KaTeX and docx are licensed under the MIT License, Pyodide under the Mozilla Public License
2.0. Details are in [thirdpartylibs.xml](thirdpartylibs.xml) and `thirdparty/build/LICENSES.txt`.
