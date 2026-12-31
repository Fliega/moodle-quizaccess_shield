<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Shield. The timeline of one attempt: question text was copied, the quiz was left for 22 seconds, and 485 characters were pasted 0.9 seconds after returning. The teacher reads one sentence about it. What Shield cannot know is why. A hint is no proof."></picture>

Shield is a quiz access rule for Moodle 4.5 to 5.3. It notes what the browser does during an attempt and turns it into
sentences like the one above. It does not end attempts, does not change grades, and does not say that somebody cheated.

> [!WARNING]
> Nobody has measured yet how often the signals are wrong with real students. They were tested with simulated behaviour, and not
> against tools that solve quizzes with a language model. Use a hint to start a conversation, never as the only reason for a
> penalty, and tell learners in the exam rules that Shield is used.

<p align="center">
<a href="https://github.com/Fliega/moodle-quizaccess_shield/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/admin-guide.md#scoring"><img src="docs/images/button-findings.svg" width="250" alt="Every finding and its weight"></a>
<a href="docs/reference.md#known-limitations"><img src="docs/images/button-limits.svg" width="152" alt="What it misses"></a>
</p>

You choose one of three modes for each quiz:

| Silent | Active proctor | High security |
|---|---|---|
| Records signals. Learners see no notice. | Learners confirm a notice first. Interruptions become visible, and teachers are told about flagged attempts. | Also marks interrupted attempts for review, and can draw question text as a picture. |

Question text can carry an invisible mark. If it turns up on a website, the leak decoder names the attempt it was copied from.
That is not always the person who published it.

<details>
<summary><b>What is stored about a learner?</b> Times and counts, no keystrokes and no texts.</summary>

<br>

A score, a status, and events such as "left the quiz for 22 seconds". The replay of an essay knows only how long the text was at
each moment. After 180 days the data are deleted, unless you change that. No other server gets anything.
[More on privacy](docs/reference.md#security-and-privacy).

</details>

<details>
<summary><b>Learners with a screen reader</b> need an exception</summary>

<br>

The mark uses look-alike letters, and these change what a screen reader says. Give these learners the capability *Receive
unmodified question text* (`quizaccess/shield:bypassobfuscation`). No role has it at first.

</details>

<details>
<summary><b>Can it be fooled?</b> Yes.</summary>

<br>

An extension that reads the page before Shield has started sees the original text. Somebody with developer tools can keep the
heartbeat running. Attempts in the Moodle App are not recorded. And many harmless extensions, such as password managers, look
unusual; they get a low weight, and you can allow them. The list of known solver extensions is empty at first: your exam team has
to keep it.

</details>

**Install:** upload the ZIP under *Site administration > Plugins > Install plugins* (folder `mod/quiz/accessrule/shield`, from
Moodle 5.1 `public/mod/quiz/accessrule/shield`). Then set *Use Shield* to *Yes* in a quiz.

## Quality

<details>
<summary>A trial exam with 233 open attempts, and logins that ended in the middle. Not tried with real cheating tools, Safari or phones.</summary>

<br>

| What | How much (version 3.1.2; the rows marked * were measured with 3.1.0) |
|---|---|
| Unit tests | 86 tests with 431 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 22 scenarios with 395 steps in Chrome, Moodle 4.5 and 5.3, with accessibility checks |
| JavaScript tests | 66 tests, also with a server that refuses, hangs or has ended the login |
| Trial exam (version 3.0.5) | 233 open attempts, 7 browsers at once: four students, a teacher and the tutor of one group |
| Outages during the trial * | server silent, refusing, answering 503, needing 8 seconds for each answer, and logins that ended |
| Security * | 8 roles and visitors on all pages and services, foreign attempts, invented and huge values |
| Load * | 227 attempts with 60 events each: 5 ms and 13 database reads for one request; 82 ms for one refresh of the live console |
| Shared wrong answers * | network addresses for 400 finished attempts found in 2 ms in a log of 1.5 million entries |

Moodle 5.0 to 5.2 are checked by the automatic tests of the repository only. Also not tested: this version in Firefox (3.1.1 was), Firefox with many learners, and a
real screen reader. The times come from one development machine. The [test plan](docs/TEST_PLAN.md) says how to repeat it.

</details>

---

[Administration](docs/admin-guide.md) | [Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
