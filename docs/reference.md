# Shield: reference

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

## Compatibility

| | |
| --- | --- |
| Component | `quizaccess_shield` |
| Install path | `mod/quiz/accessrule/shield` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested), MySQL |
| Release | 3.1.0 |
| Dependencies | None. No external service is needed; the signature feed is optional. |

Learners need a browser with JavaScript.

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
