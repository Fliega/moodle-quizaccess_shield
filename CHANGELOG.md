# Changelog

Copyright 2026 Fliega (https://github.com/Fliega), GPL v3 or later.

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
