# Changelog

Copyright 2026 Fliega (http://fliega.com), GPL v3 or later.

## 3.1.3 (2027-01-01)

- The certificate of the signature feed was not checked, so somebody between the servers could have replaced the list. A certificate that
  the server does not trust is refused now, and the last list stays in use. Sites with a certificate authority of their own have to make
  it known to PHP with `curl.cainfo`.

## 3.1.2 (2027-01-01)

- Similar wrong answers: a student with two attempts was reported as the partner of himself or herself. Such findings are removed by the next
  nightly task, and the scores are calculated again.
- Similar wrong answers: with shuffled or random questions, answers to different questions were compared. Essays are left out.
- What was typed or pasted last before leaving the page could be missing.
- Events whose confirmation was lost were stored and counted twice.
- Typing in short answer fields is recorded like typing in essays.
- Live console: a person with only the right to watch it had no link on the quiz page, and got a button and tabs that were refused.
- Live console: during an outage it says that the list is old, instead of opening a window with a technical message.
- Live console: replaced findings disappear, the last chosen filter counts, and a refresh keeps the keyboard focus.
- Essay replay: long essays were cut off, and the button stayed blocked after an outage.
- Notifications go only to people who can still enter the course, and lead to a page they may open.
- Privacy: export and deletion also find a person who is only named in a finding about somebody else.
- Restoring an edited backup file no longer accepts unknown statuses and findings.

## 3.1.1 (2026-12-31)

- Findings and status texts read naturally for one and for many. They had words such as "1 paste(s)".
- Essay replay: the slider begins and ends below the curve. It was much wider than the chart.

## 3.1.0 (2026-12-27)

First stable version of the 3.x series.

- Tabs with the same attempt send their heartbeats one after the other. When two of them sent at the same moment, the server refused one, and
  as both then waited equally long, this could repeat. In bad cases the attempt had the finding *Heartbeat interruptions* although nothing was
  interrupted.
- The browser tests copy and paste with the keyboard and also run in Firefox.

## 3.0.5-beta (2026-12-26)

- When the login of a student ended during an attempt, the telemetry replaced the attempt with the login page, and text that was not saved
  yet was lost. The attempt now stays on the screen, and the quiz shows its own message about the connection.
- Pasting an own text in Greek or Cyrillic that contains a Latin word, such as an abbreviation, no longer counts as question text that came
  back. It could mark honest students for review. Findings recorded before are not changed.
- A second tab with the same attempt no longer counts as an interruption. In the modes with a heartbeat, two tabs made the heartbeats of
  each other invalid, and after one was closed the student had the finding *Heartbeat interruptions*. Findings recorded before are not
  changed.
- The live console no longer stops when the name of a student contains "<".
- Overdue attempts stay in the live console until they are submitted.
- The heatmap counts an attempt once per question for fast answers, as for all other figures. Several fast answers of one student raised the
  rate of a question before.
- Leak decoder: a text without the invisible characters is recognised by its look-alike letters also when the hidden instruction for AI
  solvers was copied with it. In short questions nobody was found before.
- Numbers a manipulated browser makes up are limited, and questions that do not exist no longer appear in the heatmap.
- A mode out of range in an edited backup file is corrected when the course is restored.
- On Moodle 4.5, the labels for the level of a finding have their colour, distances and secondary texts look like on newer versions, and texts for
  screen readers are no longer visible, such as the one beside the search field of the live console. That page was wider than a phone before.
- Requests in the background give up after 60 seconds, so that a server that never answers does not stop telemetry and live console for
  good.

## 3.0.4-beta (2026-12-26)

- The search for attempts with the same wrong answers reads only the part of the site log since the first of these attempts ended, not the
  whole log. This matters on sites with millions of log entries.

## 3.0.3-beta (2026-12-25)

- Protected question text is visible in languages that are written from right to left. It was drawn outside of its box before.
- Hints about two attempts that ended at the same time say "0 secs apart" instead of "now apart".
- Names of quizzes with characters such as `&` are shown correctly.
- Layout: long names and long ids are wrapped instead of being cut off or widening the page.

## 3.0.2-beta (2026-12-23)

Security and privacy fixes. Updating is recommended for all sites.

- The attempts report only shows the quiz it was opened for. A teacher could read the list of attempts of other quizzes.
- Quizzes with separate groups: reports, live console, heatmap, essay replay, leak decoder, course overview and notifications are limited to the groups of the teacher.
- Restoring a course maps the other student of a collusion finding to the right person, or to nobody if that student was not restored.
- Accessibility: two filter buttons of the live console have enough contrast.
- Privacy exports no longer contain the name of another student. Deleting a student also removes hints about them and corrects the scores that were based on these hints.
- Watermarks carry a signature, and the leak decoder says whether it is valid. Watermarks from earlier versions can still be decoded.
- On https sites a heartbeat without a signature counts as invalid. Invalid heartbeats count towards the event limit of an attempt.
- Tables that an upgrade kept from an earlier build are deleted after the retention period.

## 3.0.1-beta (2026-12-12)

- Fix: the attempts report failed with "Complex columns must have an alias"; the hint count column now has one.

## 3.0.0-beta (2026-12-12)

First release of `quizaccess_shield`.

- Quiz access rule with three modes (Silent, Active proctor, High security) and per-quiz options.
- Browser telemetry: extension traps, synthetic input, decoy options, copy/blur/paste, typing rhythm, pointer paths, answer timing, essay snapshots.
- Server-chained heartbeat with HMAC signature.
- Scoring with capped, admin-configurable weights; hints rendered in the viewer's language.
- Anti-scraping: zero-width canary, look-alike letters, honeypot instruction, decoys, source-order scrambling, canvas mode, class renaming.
- Leak decoder (quiz and site level), live console, question heatmap, essay replay, report builder attempts list, course overview, status page.
- Cohort analysis task, signature feed sync task, retention task, flagged-attempt notifications.
- Privacy provider, backup and restore with user data, events, PHPUnit and Behat tests, GitHub Actions CI.
- Supports Moodle 4.5 to 5.3. The specification asked for 4.1 to 4.5; 4.1 to 4.4 are out of support and lack `\mod_quiz\local\access_rule_base`.
