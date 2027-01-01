# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [1.0.2] - 2027-01-01

### Fixed

- Results of unit tests were rows of less than 24 pixels, too low to open one of several failed tests safely with a finger.
- Whoever logged in again in another tab could be refused there, because the open workspace kept asking the server in the meantime.
  It is silent now and goes on when somebody comes back to it.
- A page stopped saving for good when the server was only busy for a moment. It tries again now.
- When an activity was hidden or somebody lost access to it while writing, the page said *Saving* for ever. It says now that the
  changes are not saved, and keeps them in the browser for the next visit.
- Changes of the last visit that the server refused disappeared without a word. A message names them now.
- A workspace that could not be loaded at the start could open empty. It offers to try again now.
- An answer to a comment that was not sent yet was lost as soon as something else changed, if there were several conversations.
- A comment of a teacher and the name of a version were lost when the connection failed while saving, and could be saved twice. The
  dialog stays open now until they are saved.
- Handing in again after a lost connection led to an error although the work was handed in. It leads to the receipt now.
- PDF and web page could miss the last words.
- Whiteboard: a picture that could not be uploaded was sent again with every stroke, each time with a message. A picture that arrives
  during an outage is sent once the connection is back, and one that could not be loaded is loaded again.
- Code lab: tests in Python ran against the program as it was before the last change. Timers of a JavaScript program printed into the
  output of the next one. A connection that hung while Python was loading blocked *Run* until the page was loaded again.
- Grading: after a login in between, the form led to an error page. For a person in two groups it went back to the first group, so
  that a grade for the whole group could reach the wrong one.
- Class view: *Spotlight* was not marked when the list had been loaded anew in the meantime, and the view stopped after an ended login.
- A group phase that was started early was still announced for the planned time in the course and in the calendar.
- The section of a role stayed closed for everybody when its only holder had left the group. A member takes it over now.
- Names of roles and the hint for the tutor were cut at a `<`, as in "p<0.05".
- The receipt called people who had left the group *Deleted user*.

## [1.0.1] - 2026-12-31

### Changed

- Templates, styles and build scripts name author, copyright and license, like the other files.

## [1.0.0] - 2026-12-31

First release.

### Added

- Shared workspace of a group as document, whiteboard or code lab, with cursors, names and comments
- Saving through Moodle without a further server, faster with direct connections between browsers
- Work without a connection: changes stay in the browser and are sent later
- Sections of a document that only the people with a role can change
- Two phases: everybody alone first, then the drafts side by side in the workspace of the group
- Python, JavaScript and web pages in the browser, with unit tests
- Class view, spotlight, following, laser pointer and push-to-talk
- Replay, shares, collaboration graph and notes on large insertions
- Grading with points, scale, rubric or marking guide, comments on a passage, one grade for a whole group
- Handing in with a receipt and SHA-256 checksum, as PDF into an assignment if wanted
- Questions of a tutor through the AI provider of Moodle, off by default
- Export as PDF, Word, web page, Markdown, PNG, SVG and source code
- Templates, completion by amount of work, global search, backup and restore, course reset and privacy support

[1.0.1]: https://github.com/Fliega/moodle-mod_collabspace/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Fliega/moodle-mod_collabspace/releases/tag/v1.0.0
