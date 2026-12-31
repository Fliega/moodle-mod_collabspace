# Listing for the Moodle Marketplace

## Name

CollabSpace: group documents, whiteboard, code lab

## Short summary

Group work in real time as a Moodle activity: a shared document, whiteboard or code lab for each group. Teachers follow all groups, replay how the work came about and grade it. No extra server needed. For Moodle 4.5 to 5.3.

## Description

There are four names on the lab report. One of the four comes to see you and says that they wrote it alone. The report was made in an online document you have no access to, so all you can do is listen.

CollabSpace moves this work into Moodle. It is an activity for group work: each group of the course gets one workspace, everybody writes, draws or programs in it at the same time, and the teacher can see afterwards how it came about.

**One lab report, start to finish**

You add a CollabSpace, choose Document and the template Lab report with roles. The sections belong to roles. A person can write in their own section, and read and comment on the others. The document saves itself.

During the lesson you keep the class view open. It has a card for each group. A group is called stuck when somebody is there but nothing has changed for five minutes. That is the table you walk to.

After the deadline you open the replay and move the slider. Each author has a colour, and you watch the text grow. Below it are the shares of each person and all texts of 250 characters or more that arrived in one piece. Then you grade, with points, a scale, a rubric or a marking guide, for the whole group or for one person.

**Does the replay prove who did the work?**

No, and please do not use it that way. A long insertion can be somebody's own draft. The person who typed little may have had the idea. It gives you something concrete to talk about. Tell your students before they start that you can replay the work.

**The other two kinds**

The whiteboard has shapes, arrows and handwriting. The code lab runs Python, JavaScript and web pages in the browser, also with unit tests. Python comes with its standard library only, so there is no NumPy. Choose the kind of workspace carefully, because it is fixed once somebody has opened the activity.

You can also let everybody write alone first and bring the drafts together later. This works well when each member of a group has read a different paper.

**When the wifi drops**

People go on writing. The changes stay in the browser and are sent when the workspace is opened there again. What arrives after the closing time is refused.

**For the administrator**

It needs no other plugin and no collaboration server. The ZIP is about 10 MB, mostly Python. Cron has to run every minute. If the course has an Assignment, you can link it, and each member gets the handed-in work there as a PDF; that is optional.

Open pages ask Moodle for news about every two seconds, less often in large rooms. Plan with half a request per second for each learner, which makes about 60 per second for 120 people. In my trial with 200 test learners in one room, no request failed.

Browsers in the same network can also connect to each other directly. This is faster and is needed for push-to-talk, which also requires HTTPS. Then people in a workspace can find out each other's network address. You can switch it off under Site administration > Plugins > Activity modules > CollabSpace.

**Not tried, not possible**

I have not tested it on Safari or iPads, nor voice between different networks. Drawing needs a mouse, pen or finger. The Moodle app opens the activity in the browser.

**Where the work is kept**

Texts, drawings, history, comments and grades are in your Moodle database. If somebody asks for deletion, the common work stays without their name. Voices are not recorded.

Two things can involve an outside service, and both are off at first: a connection server for direct connections between networks, and a tutor that asks the group questions. The tutor sends the text of the workspace to the AI provider of your site.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. CollabSpace. Lena, Noah and Amira write at the same time in one lab report, each in the section of their role. A slider below replays the twelve steps in the colours of the three.
2. A lab report written by a group: each section belongs to certain people, the cursor of a second author is visible, and the list on the right shows who is here.
3. The whiteboard of a group with a sketch of a system: client, gateway, service, cache and database, and the pointer of another student.
4. The code editor of a group: a Python function on the left, the result of the tests on the right, four of four passed.
5. The class view for teachers: every group at a glance with its text, who is present, who wrote how much, and who has handed in.
6. The replay of a document: a slider goes back in time and colours show who wrote which sentence.

## Tags

collaboration, group work, whiteboard, real-time editing, coauthoring, pair programming, jigsaw, rubric

## Links

- Source code: https://fliega.github.io/#plugin=moodle-mod_collabspace
- Documentation: https://github.com/Fliega/moodle-mod_collabspace#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_collabspace/issues
