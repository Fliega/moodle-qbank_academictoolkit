# Listing for the Moodle plugins directory

## Name

Academic Toolkit: question bank quality and exam blueprints

## Short summary

Question bank plugin for Moodle 5.0 to 5.3: check questions for errors, see difficulty and discrimination, map learning outcomes and Bloom levels, review drafts and build a quiz from an exam blueprint.

## Description

A shared question bank grows for years. Then an exam is due, and nobody can say which questions were used last term, which ones were too easy, and whether all learning outcomes are covered. Academic Toolkit adds this information to the question list and helps to build the exam from it.

### Checking single questions

Every saved question goes through a set of checks. They find images without alternative text, tables without headers, missing or duplicate answers, a correct answer that is much longer than the others, words such as "always" and "never", and feedback that gives the answer away.

New columns show the state of these checks, the quizzes that use a question, and its facility and discrimination from the quiz statistics report. Weak questions are collected for a second look. A question can be opened in place to see its answers and, after an analysed quiz, how often each option was chosen.

### Working as a team

Drafts can be assigned to a reviewer, who approves them or sends them back with a comment. Imports from GIFT and Moodle XML are checked before anything is saved, and questions that closely resemble existing ones are marked.

### Planning an exam

- Assign learning outcomes and Bloom levels, one by one or in bulk
- See gaps in a coverage matrix and export it as CSV or PDF
- Write a blueprint with rules for category, outcome, level, number and marks
- See at once how many questions match, then create the quiz
- Leave out questions that were used recently, by default in the last 180 days
- Make variants of a question from a table of values

### Choosing what a bank shows

A small bank for weekly quizzes does not need all of this. Each bank has a purpose: General, Accreditation and outcomes, High-stakes exam, or Full suite. The purpose decides which columns and pages appear. Administrators can define presets for course categories and lock them.

### For departments

Managers get a dashboard for each course category. It shows exam readiness, outcome coverage and open reviews of the courses, and they can send a reminder to the course leads. Every week, authors are told about their questions that were used too often or hardly separate strong from weak students.

### Permissions

Non-editing teachers can view the columns, details and overview. Editing teachers and managers can change the purpose of a bank, approve drafts, write blueprints and create variants. The normal question and quiz rights of Moodle apply as well. Nothing is added for students.

### Privacy

The plugin stores who reviewed a question and with which comment, who is assigned as reviewer, and who last changed a bank, blueprint or preset. Question statistics are totals without names. All data stays on your site: no outside service is contacted, and AI is not used. The Privacy API exports this data for GDPR requests. On deletion, review entries are removed and other references lose the user.

### Setup

1. Install the plugin and make sure that cron runs. A background task then checks the existing questions.
2. Adjust the limits under Site administration > Plugins > Question bank plugins > Academic Toolkit > Defaults.
3. Open a question bank and choose its purpose above the question list.
4. After an exam, open the quiz statistics report and calculate the statistics. An hourly task reads the results.

If you uninstall the plugin, your questions, quizzes and tags remain.

### Before you decide

- Moodle 5.0 or later is required.
- Statistics are only as recent as the last calculation in the quiz statistics report. With few attempts they say little.
- The checks follow fixed rules. They cannot judge whether a question is correct or fair.
- Alternative text can be added directly only while the latest version of a question has no attempts.
- For calculated questions, the wildcards of Moodle are the better choice than variants.

### How it was tested

Version 1.1.1 was checked with 106 unit tests and 13 browser scenarios in Chrome and Firefox. A bank with 2,000 questions and an import of 200 questions were tried with version 1.0.3. Safari, screen readers and larger banks were not part of these tests.

## Tags

question bank, item analysis, exam blueprint, learning outcomes, Bloom taxonomy, question review, quiz statistics, assessment

## Privacy field

The plugin stores who reviewed a question and with which comment, who is assigned as reviewer, and who last changed a bank, blueprint or preset. Question statistics are totals without names. No data is stored about students, no outside service is contacted and AI is not used. The Privacy API supports export and deletion: review entries are removed and other references lose the user.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qbank_academictoolkit
- Documentation: https://github.com/Fliega/moodle-qbank_academictoolkit#readme
- Issue tracker: https://github.com/Fliega/moodle-qbank_academictoolkit/issues
