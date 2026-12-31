# Listing for the Moodle Marketplace

## Name

CollabSpace: group documents, whiteboard, code lab

## Short summary

Real-time group work as a Moodle activity: shared document, whiteboard or code lab for each group, with class view, replay, contributions, rubric grading and offline work. No further server needed. For Moodle 4.5 to 5.3.

## Description

CollabSpace gives each group of a Moodle course a workspace in which all members write, draw or program at the same time. Students see the cursors of the others, comment on passages and go on working without a connection. Teachers see all groups on one page, can replay how the work came about, and grade it in Moodle.

It is a single activity without dependencies. All changes are stored in the database of your Moodle site, and all libraries come with the plugin.

### Three kinds of workspace

- Document: headings, tables, checklists, pictures and LaTeX formulas. Mention somebody with @.
- Whiteboard: shapes, arrows, handwriting and pictures, for diagrams, sketches and mind maps.
- Code lab: Python, JavaScript and web pages run in the browser, also with unit tests.

### For students

- See who is present and what the others are working on.
- Undo only your own changes, name a version, and see who wrote what.
- Download the result as PDF, Word file, web page, Markdown, picture or source file.
- Keep working when the network fails. Changes are sent when it is back.
- Hold a button to talk to the people in the same workspace.

### For teachers

- Give each section of a report to a role, such as Methodology or Data analysis. Others can read and comment on it, but not change it.
- Let everybody work alone first, and bring the drafts together in the workspace of the group (jigsaw).
- Follow all groups in the class view, with a preview, the people present and groups that are stuck.
- Show the workspace of one group to everybody, with a laser pointer.
- Replay the history, and see the share of each person, who worked together, and large insertions.
- Grade with points, scale, rubric or marking guide, for one person or the whole group, with comments on a passage.
- Let groups hand in: a receipt with a checksum is stored, and each member can get a PDF in an assignment.
- Start from templates for a lab report, paper review, system diagram, mind map or pair programming.

### For administrators

- Works after the installation without any setting. Cron has to run.
- Direct connections between browsers make the exchange faster. They can be switched off.
- Limits for the size of workspaces, for the history and for the tutor.
- Backup and restore, course reset, completion, global search and separate groups are supported.

### Outside services

None is needed, and none is used by default. An administrator can choose a STUN server (stun.cloudflare.com, stun.l.google.com or an own one), so that browsers in different networks can connect directly. Such a server learns the network addresses of the people, not the content. The optional tutor uses the AI provider that is set up in Moodle.

### Privacy

Work, history, comments, contributions, grades and receipts are stored in Moodle. The Privacy API covers export and deletion. After a deletion the common work of the group stays, without the name of the person. Learners should know that the history of their work can be replayed. With direct connections, people in the same workspace can learn the network address of each other. Voices are not recorded. Code of students runs in a protected frame of the browser without access to the network or the account.

### Optional tutor

If switched on in an activity, a group can ask for a question that helps it on. The text of the workspace is sent to the AI provider of your site, without the names of the authors. The tutor is told to ask questions and not to give solutions. It is a language model and can be wrong.

### Setting up

1. Install the plugin and create groups in the course.
2. Add a CollabSpace activity, choose document, whiteboard or code lab, and a template.
3. Open the class view to see the groups at work.

### Limits

- In rooms with many people, changes of others can take a few seconds to appear.
- Voice needs HTTPS and a direct connection.
- Python comes with its standard library only.
- In the Moodle App the activity opens in the browser.

### Tests

Version 1.0.1 was checked with 119 unit tests on Moodle 4.5 and 5.3 (PostgreSQL, MariaDB and MySQL), 7 browser scenarios with accessibility checks, and a trial with 200 learners in one workspace. These figures do not replace a trial on your own site.

## Tags

collaboration, group work, whiteboard, real-time editing, coauthoring, pair programming, jigsaw, rubric

## Links

- Source code: https://fliega.github.io/#plugin=moodle-mod_collabspace
- Documentation: https://github.com/Fliega/moodle-mod_collabspace#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_collabspace/issues
