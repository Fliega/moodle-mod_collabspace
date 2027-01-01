# Test plan

How to repeat the tests of CollabSpace, take over testing, or find the cause of a fault.

| Tester | Date | Plugin version | Moodle, PHP, database | Browser and device | Site |
| --- | --- | --- | --- | --- | --- |
| | | | | | |

Boxes in the repository stay empty. Copy the file and tick your own copy.

- [Setup](#setup)
- [Test data](#test-data)
- [Automatic tests](#automatic-tests)
- [Smoke test](#smoke-test)
- [Cases](#cases)
- [Trial with a full class](#trial-with-a-full-class)
- [Figures](#figures)
- [Finding the cause of a fault](#finding-the-cause-of-a-fault)

## Setup

- Moodle 4.5 (lowest version) and 5.3 (highest version), PHP 8.3, PostgreSQL 17; unit tests also on MariaDB 11.8 and MySQL 8.4.
- Chrome and Firefox. Two browser windows with different users, a private window helps. A phone, and an iPad with Safari if there is
  one.
- Cron every minute, developer debugging on.
- For voice and the microphone: HTTPS, or `localhost`.
- For the tutor: an AI provider in Moodle with the action *Generate text*, for example a local Ollama with `qwen2.5:7b`.

## Test data

| What | Details |
| --- | --- |
| Course | *Research Methods & Statistics*, short name RMS-101, separate groups, completion on |
| Groups | 12 groups with 4 learners each |
| Ruth Adler (`teacher`) | Editing teacher |
| Ben Okafor (`tutor`) | Non-editing teacher, in no group |
| Lena Vogt (`s1`), Noah Lindqvist (`s2`), Amira Haddad (`s3`), Mateo Rossi (`s4`) | Group 1 |
| Sofia Novak (`s5`), Jonas Weber (`s6`) | Group 2 |
| *Lab report: enzyme kinetics* | Document, *Lab report with roles*, linked to the assignment *Lab report (hand in)* |
| *System design* | Whiteboard, *System diagram* |
| *Pair programming: median* | Code lab, *Pair programming with unit tests*, Python |
| *Paper review* | Document, two phases |
| *Notes* | Document, empty |
| *Timed report* | Document with a rubric (Argument, Sources), closing time in two minutes, *Hand in at the end* |

A full class is made by a script, for test sites only:

```bash
php mod/collabspace/tests/manual/class.php --course=LOAD-1 --learners=200 --size=4 --steps=5
```

It enrols the learners in groups and writes five paragraphs or shapes for each of them into every document and whiteboard of the
course.

## Automatic tests

From the root of Moodle, with [PHPUnit](https://moodledev.io/general/development/tools/phpunit) and
[Behat](https://moodledev.io/general/development/tools/behat) set up:

| Tests | What they cover | Command |
| --- | --- | --- |
| PHP | Rights, groups, saving, roles, grading, handing in, backup, privacy, limits | `vendor/bin/phpunit --testsuite mod_collabspace_testsuite` |
| One of them | | `vendor/bin/phpunit --filter test_sections_are_open_to_their_roles_only mod/collabspace/tests/local/sync_test.php` |
| Browser | Writing, drawing, programming, grading, phases, and what happens when a login ends or a group changes | `php admin/tool/behat/cli/run.php --tags=@mod_collabspace` |
| JavaScript | Outage, silent server, ended login, lost answers, double clicks, half-written texts | `node --test 'tests/js/*.test.mjs'` |

The JavaScript tests run in the folder of the plugin, without Moodle and without installing anything. They need Node 22.15 or newer.
They load the real modules and the real Yjs, and put a small server of their own in the place of Moodle.

A pass ends with `OK (... tests, ... assertions)` and with all scenarios passed; a run with skipped tests is not a pass. Static
checks run with [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/), see `.github/workflows/ci.yml`.

The PHP code for the format of Yjs is compared with Yjs itself. `thirdparty/src/fixtures.mjs` makes random documents of several
authors, `document_test.php` reads 40 of them. After a change in `classes/local/yjs`, make some thousand with another number and run
the test with them.

Cases marked **(auto)** have an automatic test for the main path. Try them by hand too before a release.

## Smoke test

About 15 minutes, on a site that is set up. Lena and Noah in two windows, Ruth in a third.

- [ ] Lena opens *Notes* and types a sentence. *Saved* appears within two seconds.
- [ ] Noah sees the sentence and the cursor of Lena with her name.
- [ ] Both type in the same paragraph at the same time. Both windows show the same text afterwards.
- [ ] `/table` inserts a table, `@Noah` a mention, and Noah gets a message.
- [ ] *System design*: an arrow that Lena draws appears in the window of Noah.
- [ ] *Pair programming*: *Run tests* shows the result of each test.
- [ ] *Lab report*: Noah cannot type into the section of Lena.
- [ ] Network off, type, network on: the text arrives in the other window.
- [ ] Ruth sees both in the class view and opens the workspace.
- [ ] *Spotlight* shows the workspace of Group 1 to Sofia in Group 2. *End spotlight* takes it away.
- [ ] The replay plays from an empty page to the present text.
- [ ] Ruth gives a grade to the whole group. Lena sees it above the workspace.
- [ ] *Hand in* closes the workspace and shows the receipt.
- [ ] Phone, 390 pixels wide: typing works, all buttons can be reached.
- [ ] No errors in the browser console and in the log of the web server.

## Cases

### Document (Lena and Noah)

- [ ] **TP-01 Blocks.** Insert a heading, checklist, table, code block, line and quote with the menu and with `/`. Add and delete a
  row and a column.
- [ ] **TP-02 Table at the end.** Insert a table as the last block and write a line below it.
- [ ] **TP-03 Formula.** Insert `v = \frac{V_{max}[S]}{K_m + [S]}`. Click it, change it, and enter a wrong formula: the fault is shown
  and nothing breaks.
- [ ] **TP-04 Picture.** Add a photo of 8 MB by button, by drag and drop and from the clipboard. It is made smaller, the description
  is asked for, and Noah sees it. Cancel the dialog: nothing is inserted.
- [ ] **TP-05 Undo.** Lena writes, Noah writes, Lena presses *Undo*. Only the text of Lena goes. **(auto)**
- [ ] **TP-06 Comments.** Lena comments on a passage, Noah replies and marks it as done. Delete the passage: the comment says that it
  does not exist any more.
- [ ] **TP-07 Texts with signs.** Write `A & B`, `<b>x</b>`, `p<0.05`, an emoji and Arabic text. Page, preview in the class view, PDF
  and Word file show them as written. **(auto)**
- [ ] **TP-08 Downloads.** Download as PDF, Word, web page and Markdown. Headings, table, picture and list are in all four.

### Whiteboard

- [ ] **TP-10 Same shape.** Both move the same shape at the same time. Both windows show the same place afterwards.
- [ ] **TP-11 As text.** Draw three boxes with texts and two arrows. The list names the texts and both connections. **(auto)**
- [ ] **TP-12 Laser pointer.** Noah sees the pointer of Lena at the same place although his window has another size.
- [ ] **TP-13 Downloads.** PNG and SVG show the whole drawing.

### Code lab

- [ ] **TP-20 Input and output.** `print(input() + "!")` with `Zürich` in the field below prints `Zürich!`.
- [ ] **TP-21 Endless loop.** `while True: pass` is stopped after 30 seconds, *Stop* ends it earlier. The page stays usable.
- [ ] **TP-22 Protected frame.** Run JavaScript that reads `document.cookie`, `parent.document` or calls `fetch('/')`. All three
  fail.
- [ ] **TP-23 Files.** New file, new name, delete, and a second file with the same name (refused). Python can import the other file.
- [ ] **TP-24 Keyboard.** The tab key indents by four spaces in Python. *Escape*, then *Tab* leaves the editor.
- [ ] **TP-25 Changed program.** Run the tests of *Pair programming*, correct `median` in `main.py` and run them again at once. The
  result belongs to the new program. Rename `main.py`: the import in the tests fails. **(auto for the change)**
- [ ] **TP-26 Timer.** Run `setInterval(() => console.log("tick"), 500)` in JavaScript, then a program that prints `done`. No *tick*
  appears after `done`.

### Roles and phases

- [ ] **TP-30 Foreign section.** Noah types, pastes and drags text into the section of Lena. Nothing changes, and he can comment.
  A changed request to the server is refused too. **(auto)**
- [ ] **TP-31 Changing roles.** Ruth gives the role *Methodology* to Noah while he works. He can write there after a few seconds.
- [ ] **TP-32 Alone.** *Paper review*: Lena and Noah write. Neither finds the draft of the other, also not by the address. **(auto)**
- [ ] **TP-33 Together.** Ruth starts the group phase. Both windows say so, and the drafts stand in sections with the names. *Show who
  wrote what* still has the right colours. **(auto)**
- [ ] **TP-34 Start by time.** Set a start in two minutes. The phase changes with the next run of cron. **(auto)**
- [ ] **TP-35 Early start.** Set the start to next week and start the group phase by hand. Course page and calendar no longer name next
  week. **(auto)**
- [ ] **TP-36 Holder leaves.** Take Lena out of Group 1. Her section gets another member, and a role that Ruth has taken from everybody
  stays empty. **(auto)**
- [ ] **TP-37 Signs in settings.** Name a role `Proof p<0.05` and write `Ask why p<0.05 matters` as hint for the tutor. Both are
  complete when the settings are opened again, and the section shows the whole name. **(auto for the settings)**

### In the lesson (Ruth)

- [ ] **TP-40 Class view.** 12 cards, the number of people present, *Stuck* after five minutes without a change.
- [ ] **TP-41 Spotlight.** Sofia sees the workspace of Group 1 without the names of its members, and goes back to her own with *Back
  to my workspace*. **(auto)**
- [ ] **TP-42 Following.** Lena follows Ruth. Ruth scrolls, and the window of Lena moves along. *Stop* ends it.
- [ ] **TP-43 Voice.** Lena holds *Hold to talk*. Noah hears her and sees who talks. After letting go, the microphone sign of the
  browser disappears. Try Chrome and Firefox.
- [ ] **TP-44 Tutor.** *Ask for a question* gives one question in the language of the work. The eleventh within 24 hours is refused.
  Without an accepted policy, the terms appear first. **(auto)**

### Replay, contributions, grading

- [ ] **TP-50 Replay.** Move the line to the start, the middle and the end. The text at the end is the text of the workspace.
- [ ] **TP-51 Large insertion.** Paste 300 characters from another program, then 300 from the same workspace. The first is listed as
  pasted from elsewhere, the second as moved. **(auto)**
- [ ] **TP-52 Shares.** Lena writes 300 characters, Noah 100: 75 and 25 percent. Noah deletes 200 of Lena: 50 and 50. **(auto)**
- [ ] **TP-53 Grade for the group.** Comment on a passage, grade 82, *Grade and feedback for all 4 members*. Lena sees nothing before
  saving, and grade and comment afterwards. **(auto)**
- [ ] **TP-54 Rubric.** Fill in the rubric of *Timed report*. It fits into its column at 1366 and 390 pixels. The grade is right in
  the gradebook. **(auto for the grade)**
- [ ] **TP-55 Hidden grade.** Hide the grade in the gradebook. Lena sees neither grade nor comments. **(auto)**
- [ ] **TP-56 Two groups.** Put Lena into Group 2 as well. Open her in the grading, choose the workspace of Group 2 and grade *all
  members*. Sofia gets the grade, Noah does not, and the page still shows Group 2. **(auto)**
- [ ] **TP-57 Break while grading.** Type a grade, delete the session cookie, save and log in. The same person and workspace are open.
  The grade has to be typed again. **(auto)**

### Handing in

- [ ] **TP-60 Hand in.** Lena hands in while Noah is typing. His window becomes read-only. The receipt shows checksum and shares.
  **(auto)**
- [ ] **TP-61 Assignment.** After cron, all four members have a PDF in the assignment. A file that Noah had submitted before is still
  there. **(auto)**
- [ ] **TP-62 Open again.** Ruth opens the workspace again, Noah writes, and it can be handed in a second time.
- [ ] **TP-63 Closing time.** At the closing time all windows become read-only. The workspace is handed in by the next run of cron.
  **(auto)**
- [ ] **TP-64 Completion.** *Own work is needed* with 20 characters: done for Lena after 20 characters, not for Noah. **(auto)**
- [ ] **TP-65 Lost answer.** Developer tools: block the answer of `mod_collabspace_export_assign` once the request is sent, then hand in
  again. The receipt appears, and there is one. **(auto)**
- [ ] **TP-66 Left after writing.** Lena writes, Noah hands in, and Ruth takes Lena out of the group. The receipt lists her share without
  calling her *Deleted user*. **(auto)**

### Courses, roles and data

- [ ] **TP-70 Other group.** Sofia opens the address of the workspace, the replay, the export and a picture of Group 1. All are
  refused. **(auto)**
- [ ] **TP-71 Tutor without a group.** Ben, in no group and without the right to see all groups, sees no workspace. **(auto)**
- [ ] **TP-72 Template.** Change the template after Group 1 has started. Group 1 keeps its text, Group 5 gets the new one. **(auto)**
- [ ] **TP-73 Copy and restore.** Duplicate the activity, and restore a backup with user data into a new course. Text, authors,
  replay, comments and grades are there. **(auto)**
- [ ] **TP-78 Receipt after a restore.** Restore a course with handed in work that holds a picture on another site. The PDF of the
  receipt shows the picture. In the backup, change the picture to `src="/etc/passwd"`: the PDF has only the page with the checksum.
  **(auto for the changed content)**
- [ ] **TP-74 Reset.** Reset the course with the work of learners. The template stays, and the first phase starts again. **(auto)**
- [ ] **TP-75 Privacy.** Export and delete the data of Noah. The text of the group stays, his name is gone. **(auto)**
- [ ] **TP-76 Deleted person.** Delete the account of Jonas. Workspace, replay and grading open and show *Deleted user*.
- [ ] **TP-77 Search.** Global search finds a word from the workspace of the own group, and not from another one. **(auto)**

### Failures

- [ ] **TP-80 Network lost.** Developer tools, *Offline*, for three minutes. Write, close the tab, go online, open the page: the text
  is there and gets saved.
- [ ] **TP-81 503.** The server answers with 503 for a minute. *No connection* appears, typing goes on, and everything is saved
  afterwards.
- [ ] **TP-82 Hanging server.** The server accepts requests and does not answer. The page says so after about 20 seconds and loses
  nothing.
- [ ] **TP-83 Ended session.** Delete the session cookie while writing. The page asks for a login in a new tab and saves after the
  return.
- [ ] **TP-84 Closed while offline.** Lena is offline, Ruth sets the closing time to now. The changes of Lena are refused with a
  message, and she can still copy the text.
- [ ] **TP-85 Direct connections blocked.** Switch them off in the settings. Everything but voice works.
- [ ] **TP-86 Login in a second window.** Two windows side by side. End the session, and wait a minute at the login page before logging
  in. The login works at the first try, and the workspace saves as soon as it is clicked. **(auto)**
- [ ] **TP-87 Somebody else logs in.** End the session of Lena while she has unsaved text, and log in as Noah in the other tab. The page
  of Lena sends nothing. After a login as Lena the text is saved. **(auto for the check of the person)**
- [ ] **TP-88 Out of the group.** Noah writes, and Ruth takes him out of the group. *Not saved* appears within seconds, and nothing of
  what he writes afterwards reaches the group. The same when Ruth hides the activity; once it is visible again, his text is saved at
  his next visit. **(auto)**
- [ ] **TP-89 Half-written answers.** Begin an answer in two conversations while Noah writes a comment. Both stay, with the cursor at its
  place. **(auto)**
- [ ] **TP-95 Comment while offline.** Ruth comments on a passage, offline, and presses *Save* twice. The dialog stays with a message.
  Online, *Save* keeps the comment once. **(auto)**
- [ ] **TP-96 Picture while offline.** Drop a photo on the whiteboard, offline. One message appears. Online, Noah sees the photo after
  some seconds. Drop an SVG file and go on drawing: one message only. **(auto)**

### Look and use

- [ ] **TP-90 Widths.** Workspace, class view, replay, grading and settings at 390, 768, 1366 and 1920 pixels. Nothing is cut off,
  overlaps or scrolls sideways.
- [ ] **TP-91 Dark mode.** The same pages in dark mode of Moodle 5.3. Switch while a workspace is open.
- [ ] **TP-92 Keyboard only.** Reach the toolbar, all panels and the menu, comment on a passage and hand in. The focus is always
  visible.
- [ ] **TP-93 Screen reader.** Read a document, a comment, the text of a whiteboard and the result of tests.
- [ ] **TP-94 Magnified text.** 200 percent zoom at 1280 pixels: everything can be used.

## Trial with a full class

Repeat before a release that changes the exchange with the server, the class view or the database.

1. Create a course LOAD-1 with *Whiteboard for all* (no groups) and *Group report* (document, separate groups), and fill it with
   `class.php` for 200 learners.
2. Let 200 logged in learners ask `mod_collabspace_sync` for the whiteboard every two seconds as the page does, 20 of them with a new
   shape each time, for 35 seconds. Compare the documents of all at the end.
3. The same for *Group report* with 50 groups, 100 learners writing.
4. As Ruth: open class view, grading list and replay.
5. Open both activities in a real browser during the trial and look at them.

A pass: no failed request, no lost change, the same document for everybody in a room, class view and grading in under two seconds, no
entry in the log of the web server.

## Figures

Version 1.0.0, December 2026. Moodle 5.3 with PHP 8.3 (built-in server, six workers) and PostgreSQL 17 in containers on an Apple
laptop with ten cores.

| What | Result |
| --- | --- |
| 200 people in one whiteboard, 20 drawing, 35 s | 1,100 requests, none failed, 84 shapes, same board for all |
| Answer of the server | 72 ms median, 0.53 s for 95 percent, 10 KB |
| A shape reaches the last of the 200 | 5.6 s median |
| 50 groups of 4, 100 people writing, 35 s | 2,632 requests, none failed, 1,037 paragraphs |
| Answer of the server | 0.49 s median, 1.0 s for 95 percent (75 requests per second) |
| One person alone | 98 ms |
| Opening a workspace while 200 log in | 0.17 s median |
| Class view with 50 groups, in the browser | 0.8 s |
| Grading list with 200 learners, in the browser | 0.3 s |

In both trials the learners asked as often as the real page does, which waits longer for a slow server.

## Finding the cause of a fault

| Where | What it tells |
| --- | --- |
| State below the name of the group | *No connection*: network or server. *Not saved*: the server has refused a change. |
| Network tools of the browser, `mod_collabspace_sync` | `status` is `saved`, `missing` or `refused` |
| Developer debugging | Reason of a refused request |
| *Reports > Task logs* | `run_schedule`, `deliver_work`, `compact_deltas` |
| Table `collabspace_rooms` | `headseq` last step, `frozen` handed in, `bytes` size |
| Table `collabspace_clients` | Whom a client number belongs to; `relayed` if somebody else has handed in changes |
| Table `collabspace_receipts` | `detail` names why an assignment did not take the work |
| `chrome://webrtc-internals` | Whether a direct connection was made |

Common causes: cron does not run (phases, assignments), a cache that is not shared between servers (people are missing in the list), a
missing group.

A bug report needs the versions of plugin, Moodle, PHP and database, the browser, the kind of workspace, the steps, what was
expected, and the text of the error. Remove names and texts of learners.
