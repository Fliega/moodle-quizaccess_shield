# Shield: quiz integrity and anti-scraping (`quizaccess_shield`)

Integrity telemetry, leak watermarking and plain-language proctor hints for Moodle quizzes.

![Moodle 4.5 – 5.3](https://img.shields.io/badge/Moodle-4.5%20%E2%80%93%205.3-f98012)
![CI](https://github.com/Fliega/moodle-quizaccess_shield/actions/workflows/ci.yml/badge.svg)
![License: GPL v3+](https://img.shields.io/badge/License-GPL%20v3%2B-blue)

**Work in progress.** This plugin is still under active development. Features and behaviour may change between releases. Use at your own risk.

## Overview

Browser extensions that read a quiz page and answer it with a language model, and sites that collect question banks, are a daily problem for online exams. Shield is a quiz access rule that records what the browser does during an attempt (tab switches, copy and paste, typing rhythm, synthetic clicks, signs of automation), makes question text harder to scrape and traceable when it leaks, and turns all of it into short explanations a teacher can read in a minute.

Shield never blocks an attempt and never changes a grade. Its hints are evidence for a conversation with the student.

## Features

- **Hint cards in plain language**, for example "Question text of slot 5 was copied (158 characters), the quiz lost focus for 22 secs, and a 485-character text was pasted 0.9 s after returning."
- **Three modes per quiz**: Silent (telemetry and anti-scraping only), Active proctor (integrity notice, server-chained heartbeat, live console, notifications), High security (adds canvas rendering of question text and strict heartbeat handling).
- **Extension and automation signals**: page-world `attachShadow` trap with stack inspection, DOM watch for injected solver controls, web-accessible resource probes against an institution-maintained registry, `navigator.webdriver`, and `isTrusted=false` answer clicks.
- **Behaviour**: copy → leave → paste correlation, pastes that carry the quiz's own watermark back in (prompt echo), large pastes into empty answers, transcription-like typing (speed, corrections, rhythm), answers faster than reading, unusual pointer paths. Keys and answer text are never recorded.
- **Anti-scraping**: invisible zero-width canary with user and attempt id (checksum and signature), per-attempt look-alike letter pattern, hidden instruction for language models, hidden decoy option, optional source-order scrambling, optional canvas rendering, optional class renaming.
- **Leak decoder**: paste text found online; Shield names the attempt by its canary, says whether the signature of the canary is valid, or, when a site stripped invisible characters, by the look-alike letter pattern.
- **Live console**: cards per running attempt with filters (flagged, review, clean, unmodified text), search and a question heatmap.
- **Essay construction replay**: how an essay grew over time, typed versus pasted.
- **Cohort analysis**: pairs of attempts that share rare wrong answers and finished close together or from the same network.
- **Report builder** list of attempts (sortable, filterable, downloadable), course overview page, admin status page.
- **Question-type scoping**: only the types you choose are touched; drawing, JME, drag and drop, CodeRunner, LTI and any question with an embedded frame are skipped.
- **Accessibility bypass** through a capability, privacy provider, backup and restore, events for every action, retention task.

## Mockups

| Live console | Attempt detail |
| --- | --- |
| ![Live console](docs/screenshots/live-console.png) | ![Attempt detail](docs/screenshots/attempt-detail.png) |

| Leak decoder | Quiz settings |
| --- | --- |
| ![Leak decoder](docs/screenshots/decoder.png) | ![Quiz settings](docs/screenshots/quiz-settings.png) |

## Requirements

- Moodle 4.5 LTS to 5.3 LTS (PHP 8.1 or later, as the Moodle version requires).
- No PHP extensions or libraries beyond Moodle's own. No external services; the signature feed is optional.
- Students need a browser with JavaScript. The Moodle App does not run Shield's browser code (see limitations).

## Installation

1. Copy the folder to `mod/quiz/accessrule/shield` (Moodle 5.1 and later: `public/mod/quiz/accessrule/shield`).
2. Visit *Site administration > Notifications* to install.
3. Open *Site administration > Plugins > Activity modules > Quiz > Shield status* and check the list.

Or with Git:

```
git clone https://github.com/Fliega/moodle-quizaccess_shield.git mod/quiz/accessrule/shield
```

### Uninstalling

*Site administration > Plugins > Plugins overview > Shield > Uninstall* removes the tables, settings, tasks and any tables kept from an earlier build.

## Configuration

Quick start:

1. *Site administration > Plugins > Activity modules > Quiz > Shield: quiz integrity and anti-scraping*: keep the defaults, pick the monitored question types.
2. In a quiz, open *Integrity and anti-scraping (Shield)*, set *Use Shield* to Yes and choose a mode.
3. Give students who use screen readers the capability *Receive unmodified question text* (per quiz or course, or through a dedicated role).
4. Optional: add known solver extensions to the local signature registry or point Shield to your institution's feed.

Settings are grouped into General, Question types, Telemetry and heartbeat, Scoring (thresholds and one weight per finding), Anti-scraping, Extension signatures and Retention. Every setting has a description of what it does and what changes when you change it.

### Signature registry format

```json
{
  "extensions": [
    {"name": "Example solver", "browser": "chromium", "id": "abcdefghijklmnopabcdefghijklmnop", "probe": "assets/icon.png"}
  ],
  "selectors": ["#example-solver-root", "[data-example-solver]"]
}
```

Shield ships with an empty registry on purpose. Extension ids and their web-accessible files change; keep the list with your institution's exam team.

## Usage

- **Teachers**: quiz page > *Open the Shield integrity report*, or course *More > Quiz integrity (Shield)*. Tabs: Attempts, Live console, Question heatmap, Leak decoder.
- **Proctors**: the live console refreshes every ten seconds while the tab is visible. In Active proctor and High security modes, flagged attempts also send a notification.
- **Managers**: the site-wide leak decoder finds attempts of any quiz.

### Scoring

Each finding adds its weight, counted a limited number of times (for example *Answers selected by script*: 55, at most twice). An attempt is marked *Review* from 50 and *Flagged* from 100 by default. Tab switches and developer tools are context only and never move an attempt out of *Clean* on their own.

| Finding | Default weight | Counted |
| --- | ---: | ---: |
| Known solver extension on the page / installed | 100 | 1 |
| Browser controlled by automation software | 100 | 1 |
| Hidden decoy option selected | 100 | 1 |
| Copy, leave the quiz, paste | 85 | 2 |
| Hidden instruction copied | 80 | 1 |
| Question text came back in a paste | 70 | 2 |
| Answers selected by script | 55 | 2 |
| Large paste without typing | 50 | 2 |
| Injected solver controls | 45 | 1 |
| Heartbeat interruptions | 40 | 2 |
| Answers faster than reading | 35 | 1 |
| Even, fast typing without corrections | 30 | 2 |
| Shared rare wrong answers | 30 | 1 |
| Extension attached interface elements (not on the list) | 20 | 1 |
| Unusual pointer movement | 20 | 2 |
| Question text copied | 15 | 3 |
| Developer tools possibly open (context) | 10 | 1 |
| Quiz left (context) | 5 | 2 |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `quizaccess/shield:viewreports` | Module | Teacher, editing teacher, manager | Reports, attempt detail, essay replay, heatmap, quiz-level decoder |
| `quizaccess/shield:liveproctor` | Module | Teacher, editing teacher, manager | Live console and notifications |
| `quizaccess/shield:bypassobfuscation` | Module | none | Unmodified question text for assistive technology |
| `quizaccess/shield:manage` | System | Manager | Site-wide decoder, status page |

The bypass capability is checked without "do anything", so administrators see the protected view unless it is given to them explicitly.


## Privacy

Shield stores, per quiz attempt: a score and status, heartbeat counts, a random watermark seed, and events with timings and counts (never keystrokes, answer text or pasted text). Essay snapshots hold only the text length. The privacy provider exports and deletes all of it, including references to a deleted user in other students' collusion evidence. Exports never name the other student of a collusion finding. A scheduled task deletes data after the retention period (default 180 days), including tables an upgrade kept from an earlier build.

In quizzes with separate groups, teachers without *Access all groups* only see and get notifications about students of their own groups.

Many institutions must tell students about this processing in advance. Active proctor and High security modes show an integrity notice before the attempt; for Silent mode, mention Shield in your exam rules.

## Known limitations

- Content scripts of browser extensions run in an isolated JavaScript world. The `attachShadow` trap sees only scripts injected into the page itself; isolated scripts are caught through the DOM, synthetic clicks and the decoy, not through their stack.
- Anti-scraping runs in the browser after the page loads. An extension that reads the page before that sees the original text. Plain HTTP scrapers with a stolen session would see unmodified HTML.
- The heartbeat key is in the page. The server-issued nonce chain stops replayed heartbeats, but a determined user with developer tools can keep heartbeats running while scripts are otherwise tampered with.
- Many legitimate extensions attach Shadow DOM (password managers, grammar tools). Unknown extensions are reported with a low weight and an explanation; add harmless ids to the allow list.
- Look-alike letters and source-order scrambling change what screen readers announce. Students who need assistive technology must get the bypass capability.
- Canvas mode only applies to plain-text questions (no images, tables, formulas or links).
- The Moodle App does not run the browser code; attempts made there have no telemetry.
- Question numbers in hints are slot numbers, which can differ from the displayed number when the quiz contains description items.

## Roadmap

- Server-side watermarking of question text through an output hook, when core offers one for question rendering.
- Per-question exclusion in the quiz editor.
- Shared, signed community feed format for extension signatures.
- Report builder datasource for custom reports across quizzes.
- Moodle App support for the integrity notice.

## Contributing

Issues and pull requests are welcome. Please run `moodle-plugin-ci` locally (phpcs, phpdoc, mustache, grunt, PHPUnit, Behat) before opening a pull request, and rebuild the AMD files with `grunt amd`.

## Licence

Author: Fliega ([github.com/Fliega](https://github.com/Fliega)). Use at your own risk.

© 2026 Fliega (https://github.com/Fliega) – GPL v3 or later
