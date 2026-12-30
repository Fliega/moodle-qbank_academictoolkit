# Academic Toolkit question bank plugin for Moodle

A question bank plugin for item quality, learning outcome coverage and exam assembly in shared question banks.

[![CI](https://github.com/Fliega/moodle-qbank_academictoolkit/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-qbank_academictoolkit/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-qbank_academictoolkit?include_prereleases&label=release)](https://github.com/Fliega/moodle-qbank_academictoolkit/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Configuration](#configuration) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Mockup of a question bank with the purpose strip, the toolkit columns and the inspector drawer](docs/screenshots/question_bank.svg)

## Overview

Large exams, accreditation reports and departmental planning need more information about questions than the question
bank shows: whether items are well formed, how they performed, which outcomes they cover and how often they were used.
Academic Toolkit adds checks, statistics and workflows to the shared question banks of Moodle 5, next to the standard
columns and actions.

The plugin works with standard questions. It does not change question types or core tables, and it needs no external
services. After it is removed, every question, version, tag and quiz keeps working.

## Features

### Item quality

- **Pre-flight checks** on every saved question: missing alternative text, tables without headers, frames without
  titles, vague link text, missing or duplicated answers, conspicuously long correct answers, absolute qualifiers, and
  feedback or question text that reveals the answer. Missing alternative text can be added in the inspector.
- **X-Ray:** question text, answers with their grades and, once a quiz has been analysed, how often each option was
  chosen
- **Usage:** the number of quizzes that use a question, and whether attempts are open
- **Item statistics:** facility and discrimination from the quiz statistics report, stored for each question bank entry
  so that they are kept across versions. Weak items are listed for triage and can be moved to a revision category in
  bulk.
- **Review workflow:** drafts can be assigned to reviewers, approved, or returned with a comment. The keys J and K move
  through the queue.

### Outcomes and exams

- **Outcomes and Bloom levels:** assigned individually or in bulk and mirrored as tags. A coverage matrix shows outcomes
  against Bloom levels, with CSV and PDF export.
- **Variant Studio:** creates one native question for each row of a table of values, using `{{placeholders}}` in a
  question
- **Exam assembler:** blueprints with rules for category, outcome, Bloom level, count and mark, a live count of eligible
  questions, and assembly of a quiz in one step. A cool-down period leaves out recently used questions.
- **Import:** GIFT and Moodle XML files with checks and near-duplicates shown before anything is saved

### Departments and administration

- **Department readiness:** a dashboard for each course category with exam readiness, outcome coverage and open reviews
  of every course, and reminders to course leads
- **Policy presets:** thresholds and purposes that administrators assign to course categories, optionally locked
- **Semester hygiene:** a weekly task that counts exposure, tags questions with the term in which they were used, and
  notifies authors of over-exposed or poorly discriminating questions

### Bank purposes

The purpose of a bank determines which toolkit features it shows. Changing it takes effect without reloading the page
and does not affect other question bank plugins.

| Purpose | Features |
| --- | --- |
| General | Pre-flight checks, X-Ray, usage, review and import |
| Accreditation and outcomes | General, and outcomes with the coverage matrix |
| High-stakes exam | General, and item statistics, cool-down, variants and exam assembler |
| Full suite | All features |

## Screenshots

All images are mockups of a Moodle 5 site with sample data, not screen captures.

**Coverage matrix**

![Mockup of the coverage matrix of outcomes against Bloom levels](docs/screenshots/coverage_matrix.svg)

**Exam assembler**

![Mockup of the exam assembler with the number of eligible questions and a summary](docs/screenshots/exam_assembler.svg)

**Variant Studio**

![Mockup of the Variant Studio with a table of values and a preview](docs/screenshots/variant_studio.svg)

**Department readiness**

![Mockup of the department readiness dashboard](docs/screenshots/readiness_rollup.svg)

## Compatibility

| | |
| --- | --- |
| Component | `qbank_academictoolkit` |
| Install path | `question/bank/academictoolkit` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.1 |
| Dependencies | No additional plugins. Uses the question bank activity (`mod_qbank`) and the quiz statistics report (`quiz_statistics`) of Moodle. |

## Quality

| What | How much, version 1.1.1 |
| --- | --- |
| Unit tests | 106 tests with 633 checks, on Moodle 5.0 with PostgreSQL and on Moodle 5.3 with PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 171 steps in Chrome and in Firefox on Moodle 5.3 |
| Data | a shared bank with 2,000 questions, an import of 200 questions, a quiz with 60 attempts, backup and restore |
| Roles | author, reviewer, learner, administrator and a teacher of another course, also with ids of other banks and a wrong session key |
| Layout | overview, assembler, coverage and variants in four widths, light and dark |

The trials with data, roles and layout were done with version 1.0.3-beta. Version 1.1.1 changes only how the statistics task loads its
library: it was tried on a site updated from 1.1.0, with each task run on its own.
Not tested: Safari, screen readers and banks with more than 2,000 questions. The figures do not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-qbank_academictoolkit/blob/main/docs/TEST_PLAN.md) describes the cases, the test data and the
measured figures.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qbank_academictoolkit/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `question/bank/academictoolkit` (`public/question/bank/academictoolkit` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Make sure that cron runs. After the installation, an ad hoc task checks all existing questions.

The plugin can be disabled under *Site administration > Plugins > Question bank plugins > Manage question bank plugins*.
While disabled, it adds no columns, filters, pages or task work. Uninstalling removes its tables, settings and user
preference. Questions, versions, quizzes and tags created by the plugin are kept.

## Configuration

*Site administration > Plugins > Question bank plugins > Academic Toolkit > Defaults*

| Setting | Default | Purpose |
| --- | --- | --- |
| Default purpose | General | Purpose of banks that have not chosen one |
| Minimum discrimination | 0.15 | Questions below this index are flagged for triage |
| Critical discrimination | 0.05 | Questions below this index are reported to their authors every week |
| Lowest and highest facility | 20% and 95% | Questions outside this range are flagged as too hard or too easy |
| Cool-down | 180 days | The exam assembler leaves out questions used in an exam that closed within this period. 0 turns it off. |
| Maximum exposure | 6 | Questions used in more closed exams are reported as over-exposed |
| Questions per coverage cell | 3 | Target for each outcome and Bloom level in the coverage matrix |
| Block ready status on errors | Off | Drafts with errors cannot be approved |
| Length cluing | 45% | Reports a correct answer that is this much longer than the average wrong answer |
| Absolute qualifiers | always, never, all of the above, none of the above | Words that are reported in answers |
| Near-duplicate threshold | 85% | Similarity at which imported questions are flagged |
| Maximum variants per run | 100 | Upper limit of rows in the Variant Studio |

Policy presets are managed on a separate page in the same category.

## Quick start

1. Open a shared question bank. Choose its purpose in the strip above the question list.
2. Select *Academic toolkit* to open the overview, which lists the next steps, and the pages for coverage, exam
   assembly, import and settings.
3. After an exam, recalculate the statistics in the quiz statistics report. The hourly task reads the results.

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `qbank/academictoolkit:view` | Module | Non-editing teacher, editing teacher, manager | View toolkit columns, X-Ray and the overview |
| `qbank/academictoolkit:configurebank` | Module | Editing teacher, manager | Change the purpose and settings of a bank |
| `qbank/academictoolkit:manageblueprints` | Module | Editing teacher, manager | Create blueprints, assemble quizzes, create variants |
| `qbank/academictoolkit:approveitems` | Module | Editing teacher, manager | Approve or return drafts |
| `qbank/academictoolkit:viewdepartmentrollup` | Course category | Manager | Readiness dashboard and reminders |

The question capabilities of Moodle, such as `moodle/question:editall` and `moodle/question:add`, apply in addition.
Moving questions to the revision category needs the capabilities to move and edit them. Assembling a quiz also needs
`mod/quiz:manage` and `moodle/question:useall`.

## Web services

The functions serve the pages of the plugin through AJAX, need a login session and are not part of an external service.
They check the context and capabilities of the bank.

| Function | Parameters | Purpose |
| --- | --- | --- |
| `qbank_academictoolkit_set_bank_purpose` | `contextid`, `purpose` | Change the purpose of a bank |
| `qbank_academictoolkit_get_xray` | `questionid` | Question, answers and selection rates |
| `qbank_academictoolkit_get_lint_report` | `questionid` | Results of the checks and review history |
| `qbank_academictoolkit_quickfix_alt_text` | `questionid`, `index`, `alttext` | Set the alternative text of an image |
| `qbank_academictoolkit_review_item` | `questionid`, `decision`, `comment` | Approve or return a draft |
| `qbank_academictoolkit_get_usage` | `questionid` | Quizzes that use a question |
| `qbank_academictoolkit_set_classification` | `questionid`, `outcomecode`, `bloomlevel` | Set the outcome and Bloom level |
| `qbank_academictoolkit_get_pool_depth` | `contextid`, `rules` (JSON), `quizcmid` | Eligible questions for each blueprint rule |

Errors are returned as standard Moodle exceptions.

## Security and privacy

The plugin stores who reviewed a question with the comment, which reviewer is assigned to a draft, and who last changed
a bank profile, blueprint or policy. The Privacy API exports this data and deletes it on request: reviews are removed,
other references are anonymised. The preference to expand all rows is exported as a user preference. Item statistics are
aggregated: responses that are no answer of the question are counted without their text.

## Backup and restore

Backups of a question bank include classifications, check results, exposure counts, item statistics, the bank profile
and blueprints. Reviews are included in backups with user data.

## Known limitations

- Item statistics are as current as the last calculation in the quiz statistics report. The plugin runs no analysis of
  its own.
- Selection rates need the response analysis of Moodle, which covers questions with a limited number of responses, such
  as multiple choice, true or false, and matching. They cover the last try of everybody who has answered.
- When learners tried a question more than once within an attempt, for example with "Interactive with multiple tries", its
  selection rates appear only after somebody has opened the quiz statistics report with the setting "last try". The task of
  Moodle stores all tries together, and the last ones cannot be told from them.
- Alternative text can be added in place only while the latest version has no attempts. Otherwise a new version has to
  be created by editing the question.
- Variant placeholders are replaced as text. For calculated question types with their own datasets, their own wildcards
  are better suited.

## Roadmap

- Report builder data source for outcome coverage across banks
- Moodle App support for the review queue
- Rules that combine outcomes and Bloom levels in one row of a blueprint
- Suggestions for rewriting distractors, based on selection rates

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
