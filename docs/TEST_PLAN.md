# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browsers: ______

## Setup

- A test site with Moodle 4.5 to 5.3, debugging on DEVELOPER, and cron running every minute. Never use a site with real exams.
- HTTPS or `localhost`: the heartbeat is signed only there.
- Separate browsers or profiles for student, teacher and tutor.
- *Shield* settings: the defaults, with **Flush and heartbeat interval** 10 seconds to save time.

## Test data

From the Moodle root (inside `public` in Moodle 5.1 and later):

```bash
php mod/quiz/accessrule/shield/tests/fixtures/seed_exam.php --password=<choose one>
```

| What | Content |
|---|---|
| Course | `Exam hall "Spring" & co`, separate groups `Lab 1`, `Lab "B" & co`, `Lab 3` to `Lab 6` |
| Midterm: cells & membranes | Silent, 40 questions of seven core types, 60 minutes, 200 open attempts |
| Active proctor test | 6 questions, 20 minutes, with integrity notice |
| High security test | 6 questions, 20 minutes, scrambled text order and canvas |
| People | `teacher…`, `tutor…` (only `Lab 1`), `nogroup…` (no group), students `s1x…` to `s200x…` |

Numbers 6 and 12 are in `Lab 1`. The live console lists an attempt after the student has opened its page once.

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite quizaccess_shield_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_invented_numbers` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@quizaccess_shield` | all scenarios pass |
| Coding style | `moodle-plugin-ci phpcs --max-warnings 0 mod/quiz/accessrule/shield` | no output |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | no failures |
| JavaScript build | `npx grunt amd --root=mod/quiz/accessrule/shield` | no warnings, `amd/build` unchanged |

## Short round (about 15 minutes)

- [ ] TP-01 As `s6x…`, open *Midterm*. No notice, the questions look as without Shield, no console error.
- [ ] TP-02 Copy a question text, leave the tab for ten seconds, come back and paste 200 characters into the essay answer.
- [ ] TP-03 As `teacher…`, open the live console: the card of the student has the hint about copy, leave and paste, and a score.
- [ ] TP-04 As `tutor…`: only students of `Lab 1`. As `nogroup…`: nobody.
- [ ] TP-05 Open the detail page of the attempt and the replay of the essay answer.
- [ ] TP-06 Paste the copied question text into the leak decoder: it names `s6x…`.
- [ ] TP-07 *Active proctor test*: the notice has to be confirmed first. *Behat*
- [ ] TP-08 *High security test*: the questions are readable on the screen and scrambled in the page source.
- [ ] TP-09 Submit all three attempts. The grades are those of the quiz without Shield.
- [ ] TP-10 A student opens the report by address: refused. *Behat*

## Signals

- [ ] TP-20 Type 200 characters of your own: no finding.
- [ ] TP-21 Paste your own Russian or Greek text that contains the word *TCP*: a paste is recorded, but not as returned question text.
  *Behat*
- [ ] TP-22 Paste a sentence of the question: *Question text came back in a paste*. *Behat*
- [ ] TP-23 Click answers with a script in the console (`element.click()`): *Answers selected by script*.
- [ ] TP-24 Open the page with a browser controlled by WebDriver: the finding appears, the attempt works.
- [ ] TP-25 Switch tabs twenty times: context only, the attempt stays *Clean*.
- [ ] TP-85 Type 50 characters and go to the next page at once: the detail page has the typing burst. *Behat, JavaScript*
- [ ] TP-26 An extension id on the list of allowed extensions is not reported. *PHPUnit*
- [ ] TP-27 *Active proctor test*, network off for two minutes: *Heartbeat interruptions*, with the right length.
- [ ] TP-28 Open two tabs of the same attempt in *Active proctor*, wait 80 seconds, close one: no interruption is reported, neither while
  both are open nor afterwards. Repeat it in Firefox, and with
  three tabs while the server needs 8 seconds for each answer: the table `quizaccess_shield_events` has no new `heartbeat_invalid`. *Behat*

## Watermark and accessibility

- [ ] TP-30 Decode a text copied from two attempts: both are named.
- [ ] TP-31 Copy the text of three questions, remove the invisible characters, and tick the comparison of look-alike letters: the decoder
  names the attempt, with the number of matching words. *PHPUnit*
- [ ] TP-32 Change a character inside the watermark: the signature is not valid, and the site-wide decoder says so.
- [ ] TP-33 The tutor decodes a text of a student of `Lab 3`: no name.
- [ ] TP-34 Give a student *Receive unmodified question text* in the quiz. The page source has no invisible characters, no decoy and no
  canvas, and the console marks the card. Take it away again: protected after the next page load.
- [ ] TP-35 High security without the capability, with a screen reader: the text cannot be read. This is why the capability is needed.
- [ ] TP-36 A question in Arabic is drawn inside its box and in the right direction.

## Reports

- [ ] TP-40 Attempts: sort, filter by status, download as CSV and spreadsheet, compare with the page.
- [ ] TP-41 Heatmap: a question with copies in three of ten attempts has the rate 30. One attempt counts once, also with several fast
  answers to the same question. *PHPUnit*
- [ ] TP-42 A student named `<b>Ann</b> O'Brien` in console, attempts, detail page and download: the name as it is, never bold. The
  console goes on refreshing. *PHPUnit*
- [ ] TP-43 An overdue attempt stays in the live console until it is submitted. *PHPUnit*
- [ ] TP-44 Two attempts with the same rare wrong answers, then the hourly task: a hint for both, without the name of a student of
  another group.
- [ ] TP-45 A flagged attempt in *Active proctor* mode: one notification per proctor who may see the student. *PHPUnit*
- [ ] TP-46 Moodle 4.5 at 390 and 1366 pixels: attempts, detail page, live console, heatmap, list of quizzes, status page and decoder.
  *Flagged*, *Review* and *Clean* have a red, yellow and green label, the borders of the cards have the same colours, and the words
  *Search student* appear only inside the field.
- [ ] TP-82 Attempt with one large paste: the finding says "Times seen: 1". In the replay of this essay, both ends of the slider lie under the ends of the chart.
- [ ] TP-83 `s7x…` makes two attempts with the same rare wrong answers, then the hourly task: no hint about a partner. *PHPUnit*
- [ ] TP-84 Two students with shuffled questions, both wrong at question 3, which is a different question for each: no hint. *PHPUnit*
- [ ] TP-86 A role with *Watch the live console* and no other right of Shield: the quiz page has a link to the console. The cards have no
  *Inspect*, there are no other tabs, and the addresses of the reports are refused. *Behat*
- [ ] TP-87 As `tutor…`, open the detail page of an attempt from `Lab 3` by its address, also with the number of another quiz: no name and
  no events. *Behat*
- [ ] TP-88 Switch *Enable participation* off for a group that `tutor…` shares with students of `Lab 3`: they do not appear. *PHPUnit*
- [ ] TP-89 An essay of three hours with a paste in the last minute: the replay reaches the end and shows the paste. *PHPUnit*
- [ ] TP-90 Live console: choose *Flagged* and at once *All*. All cards are shown. A card with the keyboard focus keeps it when the list is
  refreshed. *JavaScript*

## Values a browser makes up

- [ ] TP-50 In the console of an attempt, call `quizaccess_shield_record_events` with slot 999, with a time of 9223372036854775807 and with the
  data `{"chars":1e999}`. All are accepted and limited, and the heatmap shows only questions of the quiz. *PHPUnit*
- [ ] TP-51 The same with the attempt of somebody else: refused. *PHPUnit*
- [ ] TP-52 A wrong nonce, an old nonce, a wrong signature: recorded as invalid, up to a limit. *PHPUnit*
- [ ] TP-53 More events than *Max events per attempt*: later ones are dropped, the attempt works.

## Outages

- [ ] TP-60 The login ends (delete the row in the table `sessions`) while text is typed: the attempt stays on the screen, the text too.
  *Behat*
- [ ] TP-61 The student works on one page for longer than the session timeout, autosave off: still logged in. *Behat*
- [ ] TP-62 The server does not answer, answers with 503, or refuses the connection for a minute: no message for the student, and the
  events arrive afterwards, once.
- [ ] TP-63 Every answer takes 8 seconds: no event is stored twice.
- [ ] TP-64 The live console during an outage of two minutes: a line says that the list is old, no window opens, and it goes on by itself.
  *JavaScript*
- [ ] TP-91 Open the replay of an essay while the server is off: a message, and the button can be used again. *JavaScript*
- [ ] TP-93 Offer the signature feed with a self-signed certificate and run *Sync the Shield extension signature feed*: the log says "SSL
  certificate problem", and the list from before is still in use. Name the certificate in `curl.cainfo`: the new list is loaded. *PHPUnit*
- [ ] TP-65 JavaScript switched off, or the page opened in the Moodle app: the attempt works, without telemetry.

## Data

- [ ] TP-70 Backup and restore with and without user data, also twice. *PHPUnit*
- [ ] TP-71 Duplicate the quiz: settings kept, no telemetry.
- [ ] TP-72 Edit `<tier>` to 77 in the backup file and restore it: the quiz has the mode *High security*. *PHPUnit*
- [ ] TP-73 Delete one attempt: its telemetry goes at once. Reset the course or delete the quiz: it goes with the nightly retention task.
- [ ] TP-74 Privacy export and deletion. *PHPUnit*
- [ ] TP-92 Export and delete the data of a student who is only named as the partner in a finding about somebody else. *PHPUnit*
- [ ] TP-75 Set the retention to 1 day and run the task: older telemetry is gone, the attempts of the quiz stay.
- [ ] TP-76 Switch Shield off for the site during an attempt: the next page is without it, answers are kept.
- [ ] TP-77 Update from the version before with open and finished attempts: scores, hints and settings are unchanged.

## Beside other plugins

- [ ] TP-80 Shield alone: the short round passes without Quiz timer sync and other plugins that watch an attempt.
- [ ] TP-81 Together with [Quiz timer sync](https://github.com/Fliega/moodle-local_quiztimersync) and a plugin that can lock the page, on one
  quiz: the lock covers the page, extra time reaches the countdown, and Shield does not report clicks of the lock screen.

## Real test

1. Seed 200 students and 200 open attempts, on the database and web server of the real site.
2. Four students in separate browsers, teacher and tutor with the live console.
3. Work through TP-02 to TP-06, TP-21 to TP-23 and the outages TP-60 to TP-63.
4. Let a script send 60 events for each open attempt. Measure one request, the live console, the attempts report and the heatmap.
5. Look at all report pages at 390, 768, 1366 and 1920 pixels, light and dark.
6. All four submit. One more student gives only right answers in *Active proctor test* and one in *High security test*: full grade.

Figures from version 3.0.5-beta on 26 December 2026: Moodle 5.3, PostgreSQL 18, Chrome 156, all on one development machine. They serve as a
comparison. A busy server gives other times, but the number of reads and writes should stay about the same.

| What | Measured | Limit for a pass |
|---|---|---|
| One request with 60 events, 227 attempts one after the other | 13 reads, 2 writes, 5 ms (95 %: 6 ms) | 25 reads, 50 ms |
| Attempts report, live console and heatmap, 227 attempts | 221 to 253 ms a page | 1 s |
| One refresh of the live console, 227 attempts | 82 ms | 500 ms |
| The same for the tutor with 36 attempts | 77 ms | not slower than the teacher |
| The live console goes on after an outage | 17 to 26 s after the server is back | one minute |
| Attempts with only right answers in *Active proctor* and *High security* | 6 of 6 points each | the full grade |
| Backup of a course with 253 attempts | 17 s, 676 KB | restores twice with the same events |

The number of browsers was seven: four students, the teacher, and the tutor twice. The trial fails if a student sees a message of Shield
that is not the notice at the start, or if an attempt cannot be submitted.

## Tracing a bug

- **No telemetry:** is *Use Shield* on in the quiz? Network tab: requests with `quizaccess_shield_record_events`. The function answers and
  stores nothing when the attempt is not in progress.
- **An unexpected finding:** the table `quizaccess_shield_events` has type, slot, weight and evidence as JSON. *Attempt detail* shows the same.
- **The question text looks wrong:** give the user the capability for unmodified text. If it is right then, note the question type and the
  HTML of the question.
- **The live console stops:** the answer of `quizaccess_shield_get_live_hints` in the network tab has the reason.
- **A bug report needs:** Moodle and plugin version, mode and options of the quiz, question type, browser and its extensions, and the
  events of the attempt.
