<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="CollabSpace. Lena, Noah and Amira write at the same time in one lab report, each in the section of their role. A slider below replays the twelve steps in the colours of the three."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-mod_collabspace/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/GUIDE.md#four-ways-to-use-it"><img src="docs/images/button-guide.svg" width="172" alt="Four lesson ideas"></a>
<a href="docs/GUIDE.md#for-administrators"><img src="docs/images/button-load.svg" width="178" alt="For administrators"></a>
</p>

A group hands in one report. Who wrote what? In CollabSpace the group works in Moodle, in one workspace at the same time, and
afterwards you can play back how the work came about. You choose what the workspace is:

| Document | Whiteboard | Code lab |
|---|---|---|
| tables, pictures, formulas, a section for each role | shapes, arrows, handwriting | Python, JavaScript and web pages with unit tests |

<img src="docs/screenshots/replay.png" width="100%" alt="Replay of a lab report: a slider with coloured steps, and the text in the colours of its authors">

The replay also shows large insertions and the share of each person. Neither proves anything: a pasted text can be the own draft,
and the best idea may have come from somebody who typed little. Tell the group beforehand that you can see it.

<details>
<summary><b>During the lesson</b>: all groups on one page, and who is stuck</summary>

<br>

The class view has a card for each group. *Stuck* means that somebody is there, but nothing has changed for five minutes. Show the
work of one group to everybody with the spotlight, or let everybody write alone first and bring the drafts together
afterwards.

</details>

<details>
<summary><b>At the end</b>: grades for one person or the group, and a receipt</summary>

<br>

Grade with points, a scale, a rubric or a marking guide, and comment on a passage. Handing in closes the workspace and gives a
receipt with a checksum. If you link an assignment, each member gets the work there as a PDF file.

</details>

<details>
<summary><b>If the network fails</b>, people go on working</summary>

<br>

Changes stay in the browser, also when the page is closed, and are sent the next time the workspace is opened there. What arrives
after the closing time is refused.

</details>

<details>
<summary><b>Does it need another server?</b> No. For voice between networks, yes.</summary>

<br>

Everything is checked and stored by Moodle, and pages ask for news every two seconds. In the same network, browsers also talk to
each other directly, which is faster and carries the voice. Between networks this needs a STUN or TURN server, which learns the
network addresses. You can switch direct connections off.

Plan with half a request per second for each learner working at the same moment.

</details>

<details>
<summary><b>Limits</b>: Python without NumPy, formulas as source text in PDF files</summary>

<br>

Drawing needs a pointer, but *As text* gives the content of a board. The kind of workspace is fixed once somebody has opened it. The
Moodle App opens the activity in the browser. An optional tutor that asks questions is off by default; it sends the text of the
workspace to your AI provider.

</details>

**Install:** upload the ZIP (about 10 MB, most of it Python) under *Site administration > Plugins > Install plugins*, Moodle 4.5 to
5.3. Create the groups of the course, then add a CollabSpace.

## Quality

<details>
<summary>200 learners in one room without a failed request. Not tried on Safari, iPads or with voice across networks.</summary>

<br>

| What | How much (version 1.0.2; rows marked * are from 1.0.0) |
|---|---|
| Unit tests | 129 tests with 939 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 12 scenarios with 218 steps in Chrome on both versions, with accessibility checks |
| JavaScript tests | 74 tests in Node.js 22: saving, outages, ended login, board, code lab |
| Merging * | 6,000 random documents of several authors: PHP and the browser library give the same result |
| One room * | 200 learners, 20 of them drawing: answers after 72 ms (median) and 0.53 s (95 percent) |
| 50 groups * | 200 learners, 100 of them writing, six PHP processes: nothing lost, 0.5 s (median) and 1.0 s (95 percent) |
| Failures * | server answering 503 or not at all, ended session, no network: text kept and saved later |
| Tutor * | one local model, qwen2.5:7b |

The trials were made with 1.0.0, and not repeated since. Not tested: Safari, iPhones and iPads, screen readers with real users, voice
across networks, TURN servers. The [test plan](docs/TEST_PLAN.md) shows how to repeat them.

</details>

---

[Guide](docs/GUIDE.md) | [Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
