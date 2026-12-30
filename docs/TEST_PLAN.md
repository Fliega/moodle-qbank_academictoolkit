# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 5.0 to 5.3 with PHP 8.2 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/bank/academictoolkit` (from Moodle 5.1 on `public/question/bank/academictoolkit`), installed under *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/bank/academictoolkit/tests/real/seed.php --questions=2000 --students=60 --password=choose-one
```

The script takes about half a minute. Delete the two courses and the people `qb_...` afterwards.

## Test data

| Data | Content |
|---|---|
| Course QBAT, "Statistics A & B" | shared banks and the quiz |
| "Shared bank A & B" | 2,000 questions in 20 categories "Topic 1: p<0.05" and so on, *Full suite*, outcomes and Bloom levels |
| Cloze questions | every tenth question, with two gaps. Moodle stores the gaps as 400 further entries. |
| "Second bank" | 100 true/false questions |
| "Midterm" | closed quiz with 8 questions and 60 attempts; question 8 is answered better by weaker learners |
| `qb_author` | teacher with editing rights in QBAT |
| `qb_reviewer` | non-editing teacher in QBAT |
| `qb_foreign` | teacher of another course, QBAT2 |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qbank_academictoolkit_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_gaps_of_a_cloze_question_are_not_counted` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qbank_academictoolkit` | all scenarios pass |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/bank/academictoolkit` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Open "Shared bank A & B" as `qb_author`. The strip above the list shows the purpose and 2,000 questions.
- [ ] TP-02 Change the purpose and reload. It is kept. (automatic)
- [ ] TP-03 Open *Academic toolkit*. The overview counts 2,000 questions, not 2,400. (automatic)
- [ ] TP-04 Open the coverage matrix and select a cell. The list holds the questions of the cell.
- [ ] TP-05 Open the inspector of "Q4". Question, answers and usage in "Midterm" are shown.
- [ ] TP-06 Open the exam assembler, ask for 10 questions of one outcome. The ring and the number of eligible questions
  follow. (automatic)
- [ ] TP-07 Upload a GIFT file with ten questions under *Smart import*. The preview appears.
- [ ] TP-08 Open the Variant Studio, use "$15", "x<y" and "A & B" as values. The preview shows them as text. (automatic)
- [ ] TP-09 Open all pages with 390 pixels width. No page scrolls sideways.
- [ ] TP-10 Open all pages in dark mode. Text on coloured buttons is readable.

## Working with a bank, as author

- [ ] TP-20 Start a new Cloze question from an empty cell of the matrix. The question has the outcome and Bloom level of the
  cell. (automatic)
- [ ] TP-21 Import 200 GIFT questions, 20 of them copies with another spelling. The preview marks the copies. (automatic)
- [ ] TP-22 Import "p<0.05" and "p>0.05". They are not taken for the same text. (automatic)
- [ ] TP-23 Return a draft with the comment "n<30 is small", then approve it. Both are in the review history.
- [ ] TP-24 Save a blueprint with two rules and add its questions to an open quiz. The number and marks are right, and no
  question of "Midterm" is used within the cool-down.
- [ ] TP-25 Ask for more questions than the bank has. The rule is marked, and the hint says how many are missing.
- [ ] TP-26 Recalculate the statistics of "Midterm" and run the task "sync psychometrics". Question 8 is flagged.
- [ ] TP-27 Create 100 variants. A table with 101 rows is refused.
- [ ] TP-28 Export the coverage as CSV and PDF. "p<0.05" and "A & B" are complete.
- [ ] TP-29 Open the inspector for a question with an image that learners have attempted. It names the missing alternative text
  and offers no field for it. The web service `qbank_academictoolkit_quickfix_alt_text` refuses with the reason.

## Rights per bank and category

- [ ] TP-30 `qb_reviewer` opens overview and coverage. The assembler, import and settings are refused, questions of others
  cannot be opened in the inspector.
- [ ] TP-31 `qb_foreign` calls `qbank_academictoolkit_get_xray` with a question of the bank. It refuses.
- [ ] TP-32 Call `set_bank_purpose` with the context of the site. The message says that it is not a question bank.
- [ ] TP-33 As a learner, open every page of the toolkit. None opens.
- [ ] TP-34 As manager, open the readiness page of the course category and send a reminder. Authors of drafts get one message.
- [ ] TP-35 Assign a locked policy to a category. The settings of its banks cannot be changed. (automatic)
- [ ] TP-36 Enter the outcomes "LO-1 | Explain p<0.05" and "LO-2 | Describe" in the settings and save twice. Both lines are
  complete in the settings, the matrix and the inspector. (automatic)

- [ ] TP-37 Classify five questions and download the coverage as CSV: as `qb_author` with the list of questions under the matrix, as
  `qb_reviewer` with the matrix only. After `qb_reviewer` gets the right to view own questions, the list holds only those.
  (automatic)
- [ ] TP-38 As `qb_reviewer`, open `bulk.php?cmid=...&action=retire&selected=` with the ids of questions of others. Refused, no name is
  shown.
- [ ] TP-39 Remove the author of a question over the exposure limit from the course and run "semester hygiene", then approve and return
  a draft of this person. No message is sent. While the person is enrolled as teacher, each of the three sends one. (automatic)
- [ ] TP-55 Assign a policy to a category and open the settings of a bank in another category. Move the course into the category,
  then the category of the course: the thresholds are those of the policy each time, without purging caches. (automatic)

## Failures

- [ ] TP-40 Name a blueprint, end the session in a second tab, then change a rule. A message appears, name and rules stay.
  (automatic)
- [ ] TP-41 Switch the network off and open the inspector. It closes with a message.
- [ ] TP-42 Slow the network down to 8 seconds per request and change a rule three times. The figures belong to the last
  change.
- [ ] TP-43 Click *Save* of a blueprint twice. One blueprint is stored.
- [ ] TP-47 Write a blueprint with two rules, end the session in a second tab and click *Save blueprint*. Repeat it with the
  network switched off. A message appears, name and rules stay. (automatic)
- [ ] TP-48 Ask for more questions than the bank has and click *Assemble exam*. The message names the rule and the number of
  questions, and name, rules and quiz are still there. With a smaller number it works. (automatic)
- [ ] TP-49 Slow the network down, click *Save blueprint* and press Escape. After two seconds another click says that no answer
  has arrived, and one more click saves the blueprint. (automatic)
- [ ] TP-44 Upload a file that is not GIFT or XML. The message says so, nothing is imported.
- [ ] TP-45 Delete a category that a saved blueprint uses. The blueprint opens and marks the rule.
- [ ] TP-46 Disable the plugin under *Manage question bank plugins*. The question bank works without its columns.

## Copies and deletion

- [ ] TP-50 Back up QBAT and restore it as a new course. The copy has the purpose, outcomes and Bloom levels of all 2,100
  questions. (automatic)
- [ ] TP-51 Export the personal data of `qb_author`. Reviews and blueprints are in it. (automatic)
- [ ] TP-52 Delete questions of the bank. Their figures and reviews are gone after the next run of "semester hygiene".
- [ ] TP-53 Delete a course with a bank and run "semester hygiene". The purpose and blueprints of the bank are gone, those of
  other banks stay. (automatic)

- [ ] TP-54 Let learners answer a short answer question with their own name, others with "frog" and "Frog", and recalculate the
  statistics. After the task "sync psychometrics" the name is not in the table `qbank_academictoolkit_psychometrics` and not in
  a backup without user data. The X-Ray shows one share for "frog", with both ways of writing. The same holds after the update
  from 1.0.2-beta and after restoring a backup of 1.0.2-beta. (automatic)

- [ ] TP-56 In a quiz with "Deferred feedback", 40 learners answer a multiple choice question and 5 leave it empty. Open the quiz
  statistics report and run "sync psychometrics": note the rates in the X-Ray. Let one more learner finish the quiz, wait until
  the task "Re-calculate question statistics" has run, and run "sync psychometrics" again. The rates are still there, and add up
  to 100 percent of those who answered. (automatic)
- [ ] TP-57 Repeat TP-56 with "Interactive with multiple tries", with learners who need a second try. After the task of Moodle the rates
  of this quiz are missing. They come back after somebody opens the report with "last try" and "sync psychometrics" has run.
  (automatic)
- [ ] TP-58 Run every task of the toolkit in a process of its own, as cron does, after the statistics of "Midterm" were calculated:
  `php admin/cli/scheduled_task.php --execute='\qbank_academictoolkit\task\sync_psychometrics_task'`, the same with
  `semester_hygiene_task`, and `php admin/cli/adhoc_task.php --execute` for the queued ones. Each ends with "task complete", and the first
  one names 8 entries. Version 1.1.0 stopped with "Class question_attempt not found". (loading of the library: automatic)

## Real test

Use the data of the script with 2,000 questions.

1. Open each page as `qb_author` and note the time. Goal: below five seconds.
2. Run the three tasks one by one, each twice. The second run changes nothing.
3. Import 200 questions while a colleague edits questions of the same bank.
4. Assemble an exam, let two people try it, close it and look at the statistics.

Figures from version 1.0.3-beta, Moodle 5.3 with PostgreSQL, Chrome 156, on a laptop:

| What | Measured | Limit |
|---|---|---|
| Questions counted in a bank of 2,000 with 200 Cloze questions | 2,000, with version 1.0.2-beta it was 2,400 | 2,000 |
| Preview of 200 imported questions with the search for duplicates | 0.4 s, with version 1.0.2-beta it was 8.3 s | 5 s |
| Pages of the toolkit | 1.7 to 2.4 s until the page is ready | 5 s |
| Backup and restore of 2,100 questions | 19.5 s and 24.8 s | 120 s |

## Tracing a problem

- Pages or columns are missing: look at the purpose of the bank and at a policy of its category.
- No statistics: the quiz must be closed and its statistics recalculated. The log of the task "sync psychometrics" names the
  quizzes.
- A question is not eligible: it is a draft, was used within the cool-down or is flagged for triage. The inspector shows it.
- Tables: `qbank_academictoolkit_entry_meta` holds outcome and Bloom level of each question.
- A report needs the versions of Moodle, plugin and browser, the purpose of the bank, the number of questions and the browser
  console.
