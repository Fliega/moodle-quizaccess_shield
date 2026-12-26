# Shield for Moodle

A quiz access rule that records integrity signals during quiz attempts, makes question text harder to copy and traceable
when it is published, and presents the findings as short explanations for teachers.

[![CI](https://github.com/Fliega/moodle-quizaccess_shield/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-quizaccess_shield/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-quizaccess_shield?include_prereleases&label=release)](https://github.com/Fliega/moodle-quizaccess_shield/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Administration guide](docs/admin-guide.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Attempt detail with score, hints and the replay of an essay](docs/screenshots/attempt-detail.png)

## Overview

Browser extensions that read a quiz page and answer it with a language model, and websites that collect question banks,
affect online exams at many institutions. Shield records what the browser does during an attempt, for example tab
switches, copy and paste, typing rhythm, synthetic clicks and signs of automation. It also marks question text so that a
published copy can be traced to an attempt.

Shield is switched on per quiz and works next to the other access rules of Moodle. It does not end attempts and does not
change grades. In two of the three modes, learners confirm an integrity notice before they start. The hints are evidence
for a conversation with the learner, not proof of misconduct, and each finding can have a harmless cause.

> **Status:** This is a beta release under active development. Features and behaviour may change between releases. Test it
> on a staging site before using it in production.

## Features

### Modes per quiz

- **Silent:** telemetry and anti-scraping, without a visible sign for learners
- **Active proctor:** adds the integrity notice, a signed heartbeat that makes interruptions visible, and
  notifications about flagged attempts
- **High security:** also marks attempts with interrupted heartbeats for review and offers canvas rendering of
  question text

### Integrity signals

- Extension and automation signals: interface elements added to the page, known solver extensions from a registry that the
  institution maintains, browsers controlled by automation software, and answers selected by script
- Behaviour: copy, leave and paste sequences, large pastes into empty answers, typing that resembles transcription, answers
  faster than reading, unusual pointer paths
- Cohort analysis: pairs of attempts that share rare wrong answers and finished close together or from the same network
- Essay replay that shows how a text grew, typed or pasted, based on its length

### Anti-scraping

- Invisible watermark with user and attempt id and a signature, and a pattern of look-alike letters per attempt
- Hidden instruction for language models and hidden decoy option in multiple-choice and true/false questions
- Optional scrambling of the text order in the page source, canvas rendering and renaming of the question text class
- Leak decoder that names the attempt from which a published text was copied

### Reporting and administration

- Hints in plain language, for example "Question text of slot 5 was copied (158 characters), the quiz lost focus for
  22 secs, and a 485-character text was pasted 0.9 s after returning."
- Live console with filters, search and a question heatmap
- Attempts report with sorting, filters and download, course overview and status page
- Selection of the monitored question types. Drawing, JME, drag and drop, CodeRunner and LTI questions and questions with
  an embedded frame are never changed
- Events for all actions, a retention task, and backup and restore

## Screenshots

The images are mockups with invented data.

**Live console with running attempts**

![Live console with one card per running attempt and filters](docs/screenshots/live-console.png)

| Leak decoder | Quiz settings |
| --- | --- |
| ![Leak decoder with the attempt found for a pasted text](docs/screenshots/decoder.png) | ![Shield section in the quiz settings](docs/screenshots/quiz-settings.png) |

## Compatibility

| | |
| --- | --- |
| Component | `quizaccess_shield` |
| Install path | `mod/quiz/accessrule/shield` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested), MySQL |
| Release | 3.0.5-beta (beta) |
| Dependencies | None. No external service is needed; the signature feed is optional. |

Learners need a browser with JavaScript.

## Quality

| What | How much (version 3.0.5-beta) |
|---|---|
| Unit tests | 50 tests with 226 checks, Moodle 4.5 and 5.3, PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 181 steps in Chrome |
| Trial exam | 233 open attempts, 7 browsers at once: four students, a teacher and the tutor of one group |
| Outages during the trial | server silent, refusing, answering 503, needing 8 seconds for each answer, and logins that ended |
| Security tests | 8 roles and visitors on all pages and services, foreign attempts, invented and huge values |
| Load | 227 attempts with 60 events each: 5 ms and 13 database reads for one request |
| Live console with 227 attempts | 82 ms for one refresh |
| Collusion check | the network addresses for 400 finished attempts found in 2 ms in a log of 1.5 million entries |

Moodle 5.0 to 5.2 are checked by the automatic tests of the repository only. Not tested: Firefox and Safari in the
trial exam, real phones, a real screen reader, and tools that solve quizzes with a language model. The signals were
tested with simulated behaviour, so there are no figures on how often they are wrong with real students. The times
come from one development machine. These numbers do not replace a trial on your own site. The [test
plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-quizaccess_shield/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `mod/quiz/accessrule/shield` (`public/mod/quiz/accessrule/shield` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Activity modules > Quiz > Shield status* and check the list.

Uninstalling the plugin removes its tables, settings and tasks, including tables kept from an earlier build.

## Configuration

*Site administration > Plugins > Activity modules > Quiz > Shield: quiz integrity and anti-scraping*

| Setting | Default | Purpose |
| --- | --- | --- |
| On for new quizzes | Off | Default of *Use Shield* in the quiz form |
| Default mode | Silent | Mode for quizzes that turn Shield on |
| Integrity notice before attempts | On | Learners confirm the notice in the modes Active proctor and High security |
| Monitored question types | Multiple choice, true/false, short answer, essay, matching, select missing words, numerical | Other types are not touched |
| Flush and heartbeat interval | 15 s | 1000 learners at 15 seconds cause about 67 requests per second |
| Review and flag threshold | 50 and 100 | Score from which an attempt is marked |
| Keep telemetry for (days) | 180 | Retention period |

The [administration guide](docs/admin-guide.md) contains all settings, the score of each finding and the format of the
signature registry. Shield ships with an empty registry.

## Usage

1. In the quiz settings, open *Integrity and anti-scraping (Shield)*, set *Use Shield* to *Yes* and choose a mode.
2. Give learners who use screen readers the capability *Receive unmodified question text*, per quiz or course or through a
   dedicated role.
3. During the quiz, use the live console. It refreshes every ten seconds while the tab is visible.
4. Afterwards, choose *Open the Shield integrity report* on the quiz page, or *Quiz integrity (Shield)* in the course menu
   under *More*. The report contains attempts, live console, question heatmap and leak decoder.

Managers can use a site-wide leak decoder. It says whether the signature of a watermark is valid. If a website has removed
the invisible characters, the decoder compares the pattern of look-alike letters.

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `quizaccess/shield:viewreports` | Module | Teacher, editing teacher, manager | Reports, attempt detail, essay replay, heatmap, leak decoder of the quiz |
| `quizaccess/shield:liveproctor` | Module | Teacher, editing teacher, manager | Live console and notifications |
| `quizaccess/shield:bypassobfuscation` | Module | None | Unmodified question text for assistive technology |
| `quizaccess/shield:manage` | System | Manager | Site-wide leak decoder and status page |

The bypass capability has to be given explicitly. Administrators without it see the protected view as well. In quizzes with
separate groups, teachers without *Access all groups* see and are notified about learners of their own groups only.

## Web services

| Function | Purpose |
| --- | --- |
| `quizaccess_shield_record_events` | Stores telemetry and the heartbeat of an attempt |
| `quizaccess_shield_get_signatures` | Returns the extension list for a running attempt |
| `quizaccess_shield_get_live_hints` | Returns running attempts and new hints for the live console |
| `quizaccess_shield_get_essay_replay` | Returns the development of one essay answer |

## Security and privacy

- Shield stores per attempt a score and status, heartbeat counts, a random watermark seed, and events with timings and
  counts. Keystrokes, answer text and pasted text are not stored. Essay snapshots contain only the length of the text.
- The cohort analysis compares answers, finish times and the network addresses in the Moodle log.
- Question text can contain a watermark with the user and attempt id. It shows from whose attempt a text was copied, not
  who published it.
- Shield sends no data to a language model or another external service. If a signature feed is configured, a scheduled task
  downloads it daily.
- The Privacy API is implemented for export and deletion, including references to a deleted learner in the findings of
  others. Exports do not name the other learner of a finding.
- Many institutions must inform learners in advance. In Silent mode no notice is shown, so mention Shield in the exam
  rules.

## Backup and restore

Backups contain the settings of the quiz and, if user data is included, the telemetry. When a course is restored, the other
learner of a cohort finding is mapped to the restored user, or removed if that user is not part of the restore.

## Accessibility

Look-alike letters and a scrambled source order change what screen readers announce, and canvas text cannot be read by
them. Learners who use assistive technology need the capability `quizaccess/shield:bypassobfuscation`.

## Known limitations

- Browser extensions run in a separate JavaScript environment. The interface trap sees only scripts that are injected into
  the page. Isolated scripts are detected through page changes, synthetic clicks and the decoy option.
- Anti-scraping runs in the browser after the page has loaded. An extension that reads the page earlier, or a program that
  requests the page with a stolen session, sees the original text.
- The heartbeat key is part of the page. Server-issued values prevent replayed heartbeats, but a user with developer tools
  can keep heartbeats running while other scripts are changed.
- Many legitimate extensions, such as password managers and grammar tools, add interface elements. Unknown extensions are
  reported with a low weight. Harmless ids can be added to the allow list.
- Canvas rendering applies only to plain text without images, tables, formulas or links.
- The Moodle app does not run the browser code. Attempts made there have no telemetry.
- Question numbers in hints are slot numbers. They can differ from the displayed number if the quiz contains description
  items.

## Roadmap

- Watermarking of question text on the server, once Moodle offers a hook for question rendering
- Exclusion of single questions in the quiz editor
- Shared, signed feed format for extension signatures
- Report builder data source for reports across quizzes
- Integrity notice in the Moodle app

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
