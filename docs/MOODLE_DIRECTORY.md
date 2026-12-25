# Listing for the Moodle plugins directory

## Name

Shield: quiz integrity and anti-scraping

## Short summary

Quiz access rule that gives hints on AI browser extensions, pasted answers and scripted clicks, and watermarks questions to trace leaks. A hint is not proof of cheating. Beta for Moodle 4.5 to 5.3.

## Description

Some browser extensions read a quiz page and fill in answers from a language model. Question banks appear on homework sites a few days after an exam. A teacher then has a suspicion but little to go on. Shield records technical signs during an attempt and explains them in plain sentences, so that a conversation with the student can start from facts.

### Hints, never a verdict

Shield does not accuse anyone, change grades or end attempts. Each finding adds points to a score, and an attempt above a threshold is marked for review. A score can be wrong in both directions. A password manager, a poor connection or notes pasted from a student's own draft can all cause findings, and a careful cheater may cause none. Do not base a sanction on the score alone.

### What teachers see

- Copying a question, leaving the quiz and pasting a long text shortly afterwards
- Answers selected by a script, or a browser controlled by automation software
- Typing with an even, fast rhythm, and answers given faster than the question can be read
- Pairs of attempts with the same rare wrong answers
- A replay of how the length of an essay grew, without its text

A live console shows running attempts. The report offers filters, a download and a heatmap of questions.

### Making questions harder to copy

Question text can carry an invisible watermark and a pattern of look-alike letters for each attempt. If a text appears on a website, paste it into the Leak decoder to find the attempt it was copied from. This does not say who published it. Hidden instructions and a hidden answer option can expose automated solvers.

These measures make scraping harder but cannot prevent it. They work in the browser after the page has loaded, so a program that reads the page earlier gets the original text. A photo of the screen contains no invisible characters.

### Three modes for each quiz

- Silent: records signs and protects question text; students see no notice.
- Active proctor: students confirm an integrity notice, interruptions become visible, and teachers are notified.
- High security: also marks interrupted attempts for review and can draw question text as an image.

### Data protection and duty to inform

This plugin monitors the behaviour of students. In many countries you need a legal basis, a data protection assessment and information in advance. Talk to your data protection officer before the first use.

- Stored for each attempt are a score, events with timings and counts, a watermark seed and the length of essays over time. Keystrokes, answer texts and pasted texts are not stored.
- Comparing attempts also uses saved answers, finish times and network addresses from the Moodle log.
- Silent mode shows no notice. If you use it, announce the monitoring in your exam rules, or choose another mode.
- Data is deleted after 180 days by default. The Privacy API supports export and deletion.
- Nothing is sent to an external service. If you enter the address of a signature list, it is downloaded daily.

### Accessibility

Look-alike letters, scrambled text and text drawn as an image cause problems for screen readers. Give students who use them the capability `quizaccess/shield:bypassobfuscation`. No role has it by default.

### Access to the results

Teachers, editing teachers and managers can open the reports and the live console. With separate groups, they see only students of their own groups unless they may access all groups. The decoder for the whole site and the status page are for managers.

### Getting it ready

1. Install the plugin and check the page Shield status under Site administration > Plugins > Activity modules > Quiz.
2. In the settings of a quiz, open Integrity and anti-scraping (Shield), set Use Shield to Yes and choose a mode. It is off for new quizzes.
3. Try a practice quiz with your usual browsers and tools.
4. After the exam, select Open the Shield integrity report on the quiz page.

### Known gaps

- This is a beta version, and functions may change.
- Detection of extensions is incomplete. The list of known extensions is empty at first and has to be maintained by you.
- Seven common question types are covered. Drawing, drag and drop, CodeRunner and LTI questions are left alone.
- Attempts in the Moodle App are not monitored.

## Tags

quiz access rule, exam integrity, academic integrity, AI cheating, browser extensions, watermark, question leak, proctoring

## Links

- Source code: https://github.com/Fliega/moodle-quizaccess_shield
- Documentation: https://github.com/Fliega/moodle-quizaccess_shield#readme
- Issue tracker: https://github.com/Fliega/moodle-quizaccess_shield/issues
