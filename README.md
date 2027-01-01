<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Academic Toolkit. The index card of one example question: what learners chose, facility 58 percent, discrimination 0.09 and so below the limit, four exams, in cool-down, outcome LO3, and the stamp Needs triage."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qbank_academictoolkit/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#configuration"><img src="docs/images/button-reference.svg" width="182" alt="Settings and rights"></a>
</p>

The question looks fine in the question bank. This is what the bank does not tell you: strong and weak learners get it right about
equally often, it was in an exam 40 days ago, and its picture has no description. Academic Toolkit adds this to the shared question
banks of Moodle 5.0 to 5.3, next to the usual columns.

| When | You can |
|---|---|
| you save a question | read what is wrong with it: missing alternative text, a right answer that is much longer than the others, feedback that gives it away |
| the quiz is over | see facility, discrimination and how often each answer was chosen, and collect weak questions for revision |
| you build the next exam | give rules (outcome, Bloom level, number, marks), see how many questions fit, and leave out recently used ones |
| somebody asks about coverage | open a matrix of outcomes against Bloom levels, as CSV or PDF |

Drafts can go to a reviewer, who approves or returns them. The purpose of a bank decides which of these tools it shows, so an
everyday bank stays plain.

<details>
<summary><b>If you remove it</b>, every question, version, tag and quiz keeps working</summary>

<br>

The plugin works with the standard question types and changes neither them nor the tables of Moodle. It needs no other plugin and
no external service. Uninstalling removes its own tables, settings and preference, among them classifications and reviews.

</details>

<details>
<summary><b>Several questions from one</b>: a table of values fills the placeholders</summary>

<br>

Write `{{placeholders}}` in a question, and the Variant Studio makes one ordinary question for each row of a table. The values are
replaced as text. For calculated question types, their own wildcards are better suited.

</details>

<details>
<summary><b>For departments</b>: one page with the state of every course</summary>

<br>

Managers see exam readiness, outcome coverage and open reviews for each course of a category, and can remind the course leads.
Limits can be set for a category and locked. A weekly task tells authors about questions that are used too often or separate
learners poorly.

</details>

<details>
<summary><b>Limits</b>: the figures are only as fresh as the quiz statistics report</summary>

<br>

- After an exam, recalculate the statistics in the report of Moodle. An hourly task reads them; the plugin runs no analysis of its
  own.
- Answer shares need the response analysis of Moodle: multiple choice, true or false, matching and similar types.
- With several tries in one attempt, the shares appear only after somebody has opened the report with the setting "last try".
- Alternative text can be added in place only while the question has no attempts.
- Moodle 4.5 is not supported.

</details>

**Install:** upload the [ZIP](https://github.com/Fliega/moodle-qbank_academictoolkit/releases), or copy it to `question/bank/academictoolkit` (from Moodle 5.1 under `public/`). Cron has
to run; the first task checks all existing questions. Then open a shared bank and choose its purpose above the list.

## Quality

<details>
<summary>140 unit tests, and a shared bank with 2,000 questions. Not tried on Safari, with screen readers or in larger banks.</summary>

<br>

| What | How much (version 1.1.2) |
|---|---|
| Unit tests | 140 tests with 766 checks, Moodle 5.3, PostgreSQL and MariaDB |
| Browser tests | 21 scenarios with 318 steps in Chrome, Moodle 5.3; in Firefox with version 1.1.1 |
| JavaScript tests | 40 tests in Node.js 22, among them lost connections and quick clicks |
| Data (with 1.0.3-beta) | a shared bank with 2,000 questions, an import of 200, a quiz with 60 attempts, backup and restore |
| Roles (with 1.0.3-beta) | author, reviewer, learner, administrator, teacher of another course; ids of other banks and a wrong session key |
| Layout (with 1.0.3-beta) | overview, assembler, coverage and variants in four widths, light and dark |

Version 1.1.2 was not tried again with a large bank. The
[test plan](https://github.com/Fliega/moodle-qbank_academictoolkit/blob/main/docs/TEST_PLAN.md) describes the cases, the data and
the measured figures.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
