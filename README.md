<!--
Copyright 2026 Fliega {@link https://github.com/Fliega}
Author Fliega
License GNU GPL v3 or later
-->
# Academic Toolkit for the Moodle question bank

Item quality, outcome coverage and exam assembly, right inside the question bank.

![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20%E2%80%93%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-qbank_academictoolkit/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qbank_academictoolkit/actions/workflows/ci.yml)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

`qbank_academictoolkit` is a question bank plugin for universities and colleges. Lecturers who
run large midterms and finals, programmes that report to accreditation bodies and department
chairs who need to know whether next week's exams are ready all work in the same place: the
question bank of a Moodle 5 shared bank activity. The plugin adds checks, statistics and
workflows around standard questions. It does not change any question type, does not alter core
tables and uses no AI service. Remove it and every question, version, tag and quiz keeps working.

## Key features

- **One clear workspace.** Every toolkit page shares the same header: the bank name, its
  purpose, a short sentence on what the page is for, a way back to the question list and tabs
  with icons. The overview lists the next steps (errors to fix, drafts to review, flagged items)
  with counts and direct links.

- **Bank purpose profiles.** Each shared bank is set to General, Accreditation and outcomes,
  High-stakes exam or Full suite. The purpose decides which columns, actions and filters
  appear, and switching it takes effect without reloading the page.
- **Pre-flight checks.** Every saved question is checked for missing alt text, tables without
  headers, untitled iframes, vague link text, missing or duplicated answers, length cueing in
  the correct option, absolute qualifiers and feedback that gives the answer away. Missing alt
  text can be fixed in place from the inspector.
- **Inline X-Ray.** Expand any row to see the question text, the answers with their grades and,
  once a quiz has been analysed, how often each option was chosen. Options nobody picks are
  marked.
- **Usage radar.** A badge shows how many quizzes use a question and whether attempts are open
  right now, so nobody edits an item in the middle of an exam.
- **Item statistics.** Facility and discrimination from the core quiz statistics report are
  stored per bank entry, so they survive new versions. Weak items are listed for triage and can
  be retired to a revision category in bulk.
- **Outcomes and Bloom levels.** Assign learning outcome codes and Bloom levels in bulk. Both are
  mirrored as core tags. A coverage matrix shows outcomes against Bloom levels, with CSV and PDF
  export for accreditation reports.
- **Variant studio.** Write `{{placeholders}}` in a question, paste a table of values and create
  one native question per row, grouped by a `variant-grp-` tag.
- **Exam assembler.** Save blueprints of rules (category, outcome, Bloom level, count, mark),
  watch the pool depth as you type, and fill a quiz in one step. A cool-down period keeps
  recently used items out, and the assembler suggests a shorter cool-down when a pool runs dry.
- **Review workflow.** Drafts can be assigned to reviewers, approved or returned with a comment.
  The inspector drawer supports J and K to move through the queue.
- **Smart import.** Upload GIFT or Moodle XML, see the checks and near-duplicates of every
  question before anything is saved, then import into the chosen category.
- **Department readiness.** A dashboard per course category lists every course with its exam
  readiness, outcome coverage and open review items, and sends reminders to course leads.
- **Policy presets.** Administrators define threshold presets and assign them to course
  categories, optionally locked so teachers cannot weaken them.
- **Semester hygiene.** A weekly task stamps exposure counts, tags questions with the term they
  were used in and notifies authors of over-exposed or poorly discriminating items.

## Use cases

- A lecturer in "Grundlagen der Statistik" switches the bank to High-stakes exam, builds a
  blueprint of 30 questions across six outcomes and fills the final exam in one click, leaving
  out every question used in the last 180 days.
- A programme lead in "Advanced Networking" exports the outcome coverage matrix as a PDF for the
  accreditation visit and sees at a glance that LO-4 has no questions above "Apply".
- A teaching assistant drafts 40 questions; the lead instructor works through the review queue
  with the keyboard, fixing alt text on the way.
- The Dean of Medicine assigns a locked "Staatsexamen" preset to the faculty category, then
  checks the readiness dashboard the week before the exam period.

## Screenshots

Mockups of a Moodle 5 site with the Boost theme.

![Question bank with the purpose strip, toolkit columns and the inspector drawer](docs/screenshots/question_bank.svg)

![Coverage matrix of outcomes against Bloom levels](docs/screenshots/coverage_matrix.svg)

![Exam assembler with live pool depth and summary](docs/screenshots/exam_assembler.svg)

![Variant Studio with parameter grid and live preview](docs/screenshots/variant_studio.svg)

![Department readiness dashboard](docs/screenshots/readiness_rollup.svg)

## Requirements

- Moodle 5.0, 5.1, 5.2 or 5.3 (`$plugin->requires = 2025041400`)
- PHP 8.2 or later
- The shared question bank activity (`mod_qbank`), which is part of Moodle 5
- Quiz statistics (`quiz_statistics`) for item statistics; the plugin reads what that report
  calculates and does not run its own analysis

No other plugins and no external services are needed.

## Installation

1. Copy the plugin to `question/bank/academictoolkit` in your Moodle code (from Moodle 5.1 the
   code lives under `public/`, so the path is `public/question/bank/academictoolkit`).
   With git: `git clone https://github.com/Fliega/moodle-qbank_academictoolkit.git question/bank/academictoolkit`
2. Log in as administrator and complete the upgrade, or run `php admin/cli/upgrade.php`.
3. After installation an ad hoc task checks all existing questions. Make sure cron runs.

### Quick start

1. Go to *Site administration > Plugins > Question bank plugins > Academic Toolkit > Defaults*
   and review the thresholds (discrimination, facility range, cool-down days, maximum
   exposure, outcome target).
2. Open any shared question bank. The purpose strip above the question list switches the bank
   purpose; the *Academic toolkit* button opens the overview, coverage, assembler, import and
   settings pages.
3. In the quiz statistics report, recalculate statistics after an exam. The hourly task picks up
   the results.

### Working with the other question bank plugins

Moodle builds the question bank from many `qbank_*` plugins that are all active at the same time
(columns, comments, statistics, usage, tags, previews and so on). The Academic Toolkit is one more
of them: it adds its own columns, filters, bulk actions and pages next to the core ones and
replaces none. The bank purpose is a setting of this plugin only; it decides which toolkit
features a bank shows and has no effect on the core plugins. Any column, core or toolkit, can be
hidden from the column menu of the question list, and any plugin can be switched off in
*Site administration > Plugins > Question bank plugins > Manage question bank plugins*.

### Disabling and uninstalling

- *Site administration > Plugins > Question bank plugins > Manage question bank plugins* disables
  the plugin. While disabled it adds no columns, filters, pages or task work.
- Uninstalling removes all plugin tables, settings and the user preference. Questions, versions,
  tags created by the plugin and quizzes stay in place.

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `qbank/academictoolkit:view` | Module | Teacher, editing teacher, manager | See toolkit columns, X-Ray and the overview |
| `qbank/academictoolkit:configurebank` | Module | Editing teacher, manager | Change the bank purpose and bank settings |
| `qbank/academictoolkit:manageblueprints` | Module | Editing teacher, manager | Create blueprints and assemble quizzes |
| `qbank/academictoolkit:approveitems` | Module | Editing teacher, manager | Approve or return drafts, retire items |
| `qbank/academictoolkit:viewdepartmentrollup` | Course category | Manager | Readiness dashboard and reminders |

Core question capabilities (`moodle/question:editall`, `moodle/question:add` and so on) still
apply on top of these.

## Web services

All functions are AJAX functions for the plugin's own pages, need a logged-in session and are
not added to any external service. They validate the context and capabilities of the bank.

| Function | Purpose | Parameters |
| --- | --- | --- |
| `qbank_academictoolkit_set_bank_purpose` | Change the bank purpose | `contextid`, `purpose` |
| `qbank_academictoolkit_get_xray` | Question, answers and selection rates | `questionid` |
| `qbank_academictoolkit_get_lint_report` | Check results, review history | `questionid` |
| `qbank_academictoolkit_quickfix_alt_text` | Set the alt text of one image | `questionid`, `index`, `alttext` |
| `qbank_academictoolkit_review_item` | Approve or return a draft | `questionid`, `decision`, `comment` (default empty) |
| `qbank_academictoolkit_get_usage` | Quizzes that use a question | `questionid` |
| `qbank_academictoolkit_set_classification` | Set the outcome and Bloom level of one question | `questionid`, `outcomecode` (default null), `bloomlevel` (default null) |
| `qbank_academictoolkit_get_pool_depth` | Eligible questions per blueprint rule | `contextid`, `rules` (JSON), `quizcmid` (default 0) |

Example request through `core/ajax`:

```js
Ajax.call([{methodname: 'qbank_academictoolkit_set_bank_purpose',
    args: {contextid: 512, purpose: 'highstakes_exam'}}]);
// => {purpose: 'highstakes_exam', features: ['linter', 'xray', ...], locked: false}
```

Errors come back as standard Moodle exceptions: `required_capability_exception` without the
right capability, `invalid_parameter_exception` for unknown purposes or decisions, and
`moodle_exception` with a plugin string when a bank is locked or a fix is not possible.

## Privacy

The plugin stores who reviewed a question and the review comment, which reviewer is assigned to
a draft, and who last changed a bank profile, blueprint or policy. The privacy provider exports
this data and deletes it on request: review rows are removed, other references are anonymised.
The "expand all rows" preference is exported as a user preference. Item statistics are
aggregates and contain no personal data.

## Known limitations

- Item statistics are only as current as the last calculation in the quiz statistics report.
- Selection rates in X-Ray need response analysis, which core calculates for questions with a
  limited number of responses (multiple choice, true/false, matching and similar).
- The alt text quick fix changes the latest version in place only while it has no attempts;
  otherwise edit the question to create a new version.
- Variant placeholders are replaced as text. Calculated question types with their own datasets
  are better served by their own wildcards.

## Roadmap

- Report builder datasource for outcome coverage across banks
- Moodle app support for the review queue
- Rules that combine outcomes and Bloom levels in one blueprint row
- Distractor rewriting suggestions based on selection rates

## Contributing

Issues and pull requests are welcome on GitHub. Please run `moodle-plugin-ci` (code checker,
PHPDoc, mustache, grunt and PHPUnit) before you open a pull request.

## License

GNU GPL v3 or later. See <https://www.gnu.org/licenses/>.

Author: [Fliega](https://github.com/Fliega)

Use at your own risk.
