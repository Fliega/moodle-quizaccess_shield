# Administration guide

All settings are found under *Site administration > Plugins > Activity modules > Quiz > Shield: quiz integrity and
anti-scraping*. The pages *Shield status* and *Leak decoder* are in the same category.

## Site settings

| Group | Setting | Default | Meaning |
| --- | --- | --- | --- |
| General | Enable Shield | On | When off, nothing is added to quiz pages and nothing is recorded. Quiz settings are kept |
| General | On for new quizzes | Off | Default of *Use Shield* in the quiz form |
| General | Default mode | Silent | Mode for quizzes that turn Shield on |
| General | Integrity notice before attempts | On | Confirmation before the attempt in Active proctor and High security mode |
| General | Notify proctors of flagged attempts | On | Notification in Active proctor and High security mode |
| Question types | Monitored question types | Seven core types | Multiple choice, true/false, short answer, essay, matching, select missing words, numerical |
| Question types | Also never touch | Empty | More question type names, separated by commas |
| Telemetry | Flush and heartbeat interval | 15 s | 10 to 120 seconds |
| Telemetry | Heartbeat gap | 45 s | A longer pause is recorded. Network loss and a sleeping laptop also cause gaps |
| Telemetry | Transcription speed | 110 words per minute | Faster typing with an even rhythm and almost no corrections is noted |
| Telemetry | Max events per attempt | 3000 | Later events are dropped |
| Telemetry | Max essay snapshots per attempt | 1500 | One snapshot every ten seconds while an essay changes. 0 switches the replay off |
| Scoring | Review threshold | 50 | Score from which an attempt is marked for review |
| Scoring | Flag threshold | 100 | Score from which an attempt is flagged |
| Scoring | One weight per finding | See below | 0 to 200 |
| Anti-scraping | Invisible watermark | On | User and attempt id as invisible characters in the question text |
| Anti-scraping | Look-alike letters | On | Cyrillic letters replace a few Latin letters in a pattern per attempt |
| Anti-scraping | Rename the question text class | Off | Themes or plugins that use `.qtext` lose their reference to it |
| Extension signatures | Local signatures (JSON) | Empty | Format described below |
| Extension signatures | Signature feed URL | Empty | HTTPS address of a feed in the same format, downloaded daily |
| Extension signatures | Allowed extension ids | Empty | Extensions that are never reported, one id per line |
| Retention | Keep telemetry for (days) | 180 | Older telemetry, hints and snapshots are deleted, including tables kept from an earlier build |
| Retention | Cohort analysis size | 400 | Number of the latest finished attempts per quiz that are compared |

## Settings per quiz

| Setting | Default | Meaning |
| --- | --- | --- |
| Use Shield | Site default | Switches Shield on for the quiz |
| Mode | Site default | Silent, Active proctor or High security |
| Hidden instruction for AI solvers | On | Invisible sentence in the question text for programs that pass the page to a language model |
| Hidden decoy option | On | Option in multiple-choice and true/false questions that only a script can select. It is never submitted |
| Scramble text order in the page source | Off | The reading order is restored with CSS |
| Draw question text on a canvas | Off | High security only |

High security works best with one question per page.

## Scoring

Each finding adds its weight, counted a limited number of times. By default, an attempt is marked *Review* from 50 and
*Flagged* from 100. In High security mode, heartbeat interruptions move an attempt at least to *Review*. Tab switches and
developer tools are context only and never move an attempt out of *Clean* on their own.

| Finding | Default weight | Counted |
| --- | ---: | ---: |
| Known solver extension on the page | 100 | 1 |
| Known solver extension installed | 100 | 1 |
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

## Signature registry

```json
{
  "extensions": [
    {"name": "Example solver", "browser": "chromium", "id": "abcdefghijklmnopabcdefghijklmnop", "probe": "assets/icon.png"}
  ],
  "selectors": ["#example-solver-root", "[data-example-solver]"]
}
```

The probe path must be listed as web-accessible by the extension. Shield ships with an empty registry, because extension
ids and their files change. The exam team of the institution should maintain the list.

The server has to trust the certificate of the signature feed. Otherwise the feed is not loaded, the last list stays in use, and the
status page and the log of the task *Sync the Shield extension signature feed* say "SSL certificate problem". If the institution has a
certificate authority of its own, set `curl.cainfo` in the `php.ini` of the command line to a file that holds the
usual authorities and that one.

## Technical details of the signals

- The interface trap wraps `attachShadow` in the page and inspects the call stack.
- The page is observed for injected solver controls, and web-accessible files of the registered extensions are requested.
- Automation is recognised through `navigator.webdriver`, and scripted answers through clicks with `isTrusted=false`.
- A paste that contains the watermark of the quiz is reported as returned question text.
- The invisible watermark contains a checksum and a signature. Watermarks from earlier versions can still be decoded.

## Scheduled tasks

| Task | Schedule | Purpose |
| --- | --- | --- |
| Retention | Daily, 03:00 to 03:59 | Deletes old telemetry |
| Signature feed | Daily, 04:00 to 04:59 | Downloads the configured feed |
| Cohort analysis | Hourly | Compares finished attempts |
