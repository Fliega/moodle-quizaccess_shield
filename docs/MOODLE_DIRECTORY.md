# Listing for the Moodle Marketplace

## Name

Shield: quiz integrity and anti-scraping

## Short summary

Quiz access rule for exam integrity in Moodle 4.5 to 5.3: hints on AI browser extensions, pasted answers and scripted clicks, and watermarks to trace leaked questions. A hint is not proof of cheating.

## Description

`Quiz access rule [mod/quiz/accessrule/shield]`

Shield takes notes during a quiz and shows teachers what looks unusual. It never says that somebody cheated, ends no attempt and changes no mark. You switch it on for each quiz, and it needs no other plugin.

**Highlights**

- **Signs in plain words**: "485 characters were pasted 0.9 seconds after returning to the quiz"
- **Replay**: did the answer grow by typing or arrive in one piece?
- **Leaked questions**: an invisible mark shows from which attempt a text was copied
- **Browser helpers**: hints on extensions and scripts that answer for the student
- **Three modes**: silent, visible with a notice, or strict
- **Review list**: attempts with many signs first, with limits you set
- **Same rare mistakes**: pairs of attempts that share them
- **Allowed tools**: a list for password managers and other harmless extensions

*Limits: A hint is no proof of cheating, and it can be wrong. The signs are tested with simulated behaviour only. Attempts in the Moodle app are not recorded. Tell students that you use it.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Shield. The timeline of one attempt: question text was copied, the quiz was left for 22 seconds, and 485 characters were pasted 0.9 seconds after returning. The teacher reads one sentence about it. What Shield cannot know is why. A hint is no proof.
2. List of the attempts at an online exam, sorted by score. One attempt with 135 points is flagged, two with 50 points are marked for review, and the others are clean.
3. Report on one attempt with two hints in plain sentences: question text was copied, the quiz lost focus for 22 seconds, and 485 characters were pasted 0.9 seconds after the return.
4. Replay of an essay answer as a line over time. It stays at zero, rises in red to 485 characters in one step because the text was pasted, and then grows only a little by typing.
5. Live view of a running exam with one card per student. The cards show the answered questions, the score and the hints so far, and buttons above filter by flagged, review and clean.
6. Leak decoder with a question text that was pasted from a forum. The result names the student and the attempt from which the text was copied, with the note that this need not be the person who posted it.
7. Dialog before the exam starts. An integrity notice explains to the student what the browser reports during the quiz, with a box to confirm it, and the time limit is shown below.

## Tags

quiz access rule, exam integrity, academic integrity, AI cheating, browser extensions, watermark, question leak, proctoring

## Privacy field

This plugin monitors the behaviour of students during quiz attempts. Depending on your country you need a legal basis, a data protection assessment and information of the students in advance. Stored for each attempt are a score, events with timings and counts, a watermark seed and the length of essays over time. Keystrokes, answer texts and pasted texts are not stored. The comparison of attempts also uses saved answers, finish times and network addresses from the Moodle log. In silent mode students see no notice, so announce the monitoring in your exam rules. Data is deleted after 180 days by default, and the Privacy API supports export and deletion. No data is sent to an external service; an optional signature list is only downloaded.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-quizaccess_shield
- Documentation: https://github.com/Fliega/moodle-quizaccess_shield#readme
- Issue tracker: https://github.com/Fliega/moodle-quizaccess_shield/issues
