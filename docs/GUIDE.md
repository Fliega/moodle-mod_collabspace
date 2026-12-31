# Guide

- [Adding an activity](#adding-an-activity)
- [Working in a workspace](#working-in-a-workspace)
- [Four ways to use it](#four-ways-to-use-it)
- [During the lesson](#during-the-lesson)
- [Looking at the process](#looking-at-the-process)
- [Grading and handing in](#grading-and-handing-in)
- [For administrators](#for-administrators)
- [Questions and problems](#questions-and-problems)

## Adding an activity

1. Create the groups of the course first. Each group of the activity gets one workspace. With *No groups*, everybody shares one.
2. Add a CollabSpace and choose the **kind of workspace**: document, whiteboard or code lab. It cannot be changed any more once
   somebody has opened the activity.
3. Choose what new workspaces **start with**, for example *Lab report with roles* or *Pair programming with unit tests*.
4. Save. To change the beginning, open *Template* and write as in any workspace. Workspaces that exist already stay as they are.

Other settings:

| Setting | What it does |
| --- | --- |
| Closing time | After this time nobody can change anything. Changes that were made offline and arrive later are refused too. |
| Two phases | Everybody works alone first, in a workspace that the group cannot see |
| Start of the group phase | Starts the second phase by itself. Without a time, a teacher starts it in the class view. |
| Roles | One role in each line. The document gets a section for each role. |
| Voice | Shows the push-to-talk button |
| Tutor | Groups may ask for a question that helps them on. Needs an AI provider in Moodle. |
| Linked assignment | Each member gets a PDF of the work as a submission there |
| Hand in at the end | Hands in all workspaces at the closing time |
| Own work is needed | Completion after a number of characters or shapes of the person |

## Working in a workspace

The line below the name of the group shows the state: *Saved*, *Saving* or *No connection*. There is no button to save.

**Document.** Type `/` for tables, pictures, formulas and other blocks, and `@` with a name to mention somebody. The person gets a
message.

**Whiteboard.** Works like Excalidraw. *Show everything* fits the drawing into the window. *As text* lists all texts and which
shapes are joined by an arrow.

**Code lab.** *Run* starts the open file, *Run tests* starts all tests: functions whose name starts with `test_`, or classes from
`unittest`. Text that the program asks for with `input()` goes into the field below the output. The tab key indents; press *Escape*
and then *Tab* to leave the editor.

**Side panel.** Comments, people, tutor and versions. Select a passage or a shape before you comment on it. Click the eye beside a
person to follow what they look at.

**Menu with three dots.** Show who wrote what, hand in, and download.

**Without a connection** you can go on. The changes stay in the browser, also if you close the page, and are sent when you open the
workspace in the same browser again.

## Four ways to use it

**Pair programming.** Code lab, *Pair programming with unit tests*, groups of two. One writes tests, the other the function; then
swap. The replay shows whether both have taken part.

**Jigsaw seminar.** Document, two phases. Each member reads a different paper and writes a review alone. After the start of the
group phase, all drafts stand in the workspace of the group, each in a section with the name of the author. The group writes the
synthesis below them.

**Lecture with a whiteboard.** Whiteboard, *No groups* for one common board, or groups with one board each. Use the spotlight to
show the board of one group to everybody. In a large lecture, pages ask Moodle less often, so that drawings of others appear after a
few seconds.

**Lab report with roles.** Document, *Lab report with roles*. Roles are given out by themselves when people open the workspace. As a
teacher, open the panel *People* and click a name to change roles. Everybody can read and comment on all sections.

## During the lesson

**Class view** shows a card for each workspace, renewed every few seconds. The bars show the work of each person, green for people
who are present. *Stuck* are groups in which somebody is present, but nothing has changed for five minutes.

**Spotlight** in an open workspace, or the screen symbol on a card, shows that workspace on the pages of all learners. They can go
back to their own at any time. With the laser pointer, everybody sees where you point. The names of the authors are not shown to
other groups.

**Voice.** Hold the button to talk to the people in the same workspace. The browser asks for the microphone once. Nothing is
recorded.

**Start group phase** in the class view ends the first phase for everybody. It cannot be undone.

## Looking at the process

**Replay** plays the history of a workspace. The colours belong to the authors, the marks below the line to the saved steps, and
named versions can be chosen directly.

Below it:

- *Contributions:* the share of the present text or drawing, what was added and deleted, and the minutes with changes
- *Collaboration:* a line joins people who have worked on the same passages
- *Work over time*
- *Large insertions:* texts of 250 characters or more that arrived in one piece, from elsewhere or from the same workspace

Numbers do not show who had the idea, or who explained something to the others. Use them for a conversation, not as a grade.

## Grading and handing in

Open *Grading* and choose a person. The workspace is on the left. Select a passage there and choose *Comments*, *Feedback* to
comment on it; with a rubric or marking guide you can name the criterion. The grade can be given to the whole group. Learners see
comments and grade as soon as the grade is saved, unless it is hidden in the gradebook.

Rubrics and marking guides are set up under *Advanced grading*.

**Handing in** closes the workspace for the group. The receipt holds a copy of the work, its SHA-256 checksum and the shares of the
people. If an assignment is linked, each member gets a PDF there, and files they have handed in themselves are kept. A teacher can
open the workspace again.

## For administrators

The activity works without any setting. Cron has to run every minute: it starts group phases, hands in at the closing time and
passes work to assignments. At night, it merges old steps.

**Load.** While several people are in a workspace, each page asks Moodle about every two seconds. Pages wait longer in rooms with
more than twelve people and when the server answers slowly. Plan with half a request per second for each learner at the same moment,
or raise *Seconds between two requests*. A shared cache such as Redis is recommended for the application cache if Moodle runs on
several servers; it holds who is present.

**Direct connections** need the setting *Allow direct connections*. *Connection server*:

| Choice | Meaning |
| --- | --- |
| None | Direct connections only inside of the same network. Nothing goes to another service. |
| stun.cloudflare.com, stun.l.google.com | Free public servers. They learn the network addresses of the people, not the content. |
| Own server | Address of your own STUN or TURN server, for example coturn. User name and password are sent to all browsers in a workspace. |

If a direct connection is not possible, the exchange goes through Moodle without a message.

**Content security policy.** The code lab needs `blob:` in `worker-src` or `script-src` and `'wasm-unsafe-eval'`. Moodle does not
set such a policy by itself.

**Tutor.** Set up an AI provider with the action *Generate text* in Moodle and switch the tutor on in an activity. Groups see a
text about AI first and have to accept the terms of the site.

## Questions and problems

**A learner sees "You are not in a group".** Add the person to a group of the course, or to the grouping of the activity.

**The button *Hold to talk* is missing.** Voice is off in the settings, the site has no HTTPS, or there is no direct connection to
anybody. It appears when the first connection is made.

**Changes of others arrive late.** Without direct connections, two to three seconds are normal. In large rooms it can take longer.

**"Your last changes could not be saved".** The workspace was closed or handed in while somebody was offline. Copy the text before
loading the page again.

**Python does not start.** The first start loads about 11 MB. Check whether the web server sends `.wasm` files, and look into the
browser console.

**The PDF is missing in the assignment.** Open the receipt: it names the reason, for example an assignment that takes no files or
is already closed.
