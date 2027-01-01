# Changelog

## 1.1.2

- Security: the list of quizzes that use a question named hidden quizzes and quizzes of courses that the person cannot open. They are
  only counted now. Questions can no longer be added to a quiz in a course in which the person is suspended.
- An ended session no longer costs work in the Variant Studio, the inspector and the settings. The table and the review comment stay on
  the page with a message, and after a login in another tab the next click goes on. The forms for settings, import and policies
  come back after the login; they showed an error before.
- Without a connection, the question list shows a message. Nothing happened before, because the dialogue itself had to be loaded.
  *Expand all* shows one message instead of one for each question.
- A table that is refused when variants are created is still on the page. It was empty. A file with too many rows no longer replaces the
  rows that were typed.
- Pasted tables with line breaks or quotes in a cell arrive in the right columns.
- A review comment is no longer lost when an outcome, a Bloom level or an alternative text of the same question is saved.
- After quick clicks, the inspector showed the question whose answer came last, and an approval could go to the wrong one. The last of
  several quick choices now wins, also for the purpose of the bank.
- Names of policies and blueprints keep texts such as "p<0.05".
- Limits outside of their range, such as a discrimination of 1.5, are refused in the settings and in policies.
- Two people who delete or change the same policy or blueprint at the same time no longer get an error page.
- A question that was deleted in the meantime can no longer be approved or returned. Review comments are limited to 5,000 characters.
- Authors get a message about a worn-out question once, also when a run of "semester hygiene" was interrupted.
- The readiness page of a hidden category asks for the login instead of showing an error.
- A backup file with invalid rules in a blueprint can be restored. The restore stopped with a database error.
- Messages about a single question or quiz no longer say "1 questions".

## 1.1.1

Released on 2026-12-30.

- The hourly task that reads the question statistics of Moodle stopped with the error `Class "question_attempt" not found` when no
  other task had loaded the question library before it. Difficulty, discrimination and selection rates were then not updated. The
  task loads the library itself now. Figures that were missed are read at its next run.

## 1.1.0

Released on 2026-12-27. First stable version. The code is the same as in 1.0.3-beta.

- All browser tests also run in Firefox now.

## 1.0.3-beta

- Security: what learners typed in short answer and numerical questions was stored with the statistics of the question, and got
  into backups without user data. Only answers of the question keep their own figure now, all other responses are counted
  together without their text. The update cleans the stored figures, and a restore cleans those of older backups. Backups made
  with earlier versions still contain the texts: keep them as carefully as backups with user data.
- When learners typed the same answer in different ways, such as "frog" and "Frog", only one of them was counted for the
  selection rates. All count now.
- Selection rates no longer disappear when Moodle recalculates the statistics after a quiz. The task of Moodle stores all tries, and
  the toolkit read only the last ones, as the quiz statistics report stores them. The rates cover the last try of everybody who has
  answered. People without an answer are no longer part of the total, so some rates are higher than before.
- Security: the CSV file of the coverage listed all classified questions, also for people who may not see them in the question
  bank, such as non-editing teachers. They get the matrix without the list, and people who may see only their own questions
  get those. The page for several selected questions and the preview of an import name only questions that the person may see.
- Messages about worn-out questions and review decisions go only to authors who can still open the course and the toolkit of
  the bank. People who had left the course got them, with the names of questions.
- When a course or a category is moved, its question banks follow the policy of the new category at once. The old thresholds
  and locks stayed until the caches were purged.
- The coverage matrix, the readiness figures and the checks count only the questions of the bank list. The gaps of a Cloze
  question were counted as questions of their own, so a bank with Cloze questions looked larger and less covered.
- A new Cloze question that is started from a cell of the matrix gets the outcome and Bloom level of the cell. Its first gap
  took them before.
- Descriptions of learning outcomes keep texts such as "p<0.05". The first "<" cut the whole list after it when the settings
  were saved. Outcomes that were lost have to be entered again.
- Settings and blueprints of banks in deleted courses are removed by the task "semester hygiene". They stayed in the database.
- The preview of an import looks for duplicates much faster in large banks: 200 questions against a bank of 2,000 take less
  than a second instead of eight. Texts with a "<" are compared in full.
- The rules of a blueprint stay on the page when the session has ended, the connection is lost, or the server refuses the
  blueprint, for example because a rule asks for too many questions. They were lost, and an empty form appeared. A double click no longer creates a blueprint twice.
- When the sending of a blueprint was stopped, the next click says that no answer has arrived, and another click sends it
  again. The buttons did nothing before.
- The figures of answers with a "<", such as "n<30", are complete in the X-Ray and the inspector. Figures from finished
  quizzes are shown when it is certain to which answer they belong.
- The update queues a check of all questions, because duplicates with a "<" were missed. It runs with the next cron, about
  three seconds for 2,000 questions.
- The overview, the exam assembler and the Variant Studio no longer scroll sideways on phones, and text on coloured buttons is
  readable in dark mode.

## 1.0.2-beta

- The preview of a GIFT import works again. It ended with an error for every file.
- Figures such as "16 errors" open the list of exactly these questions. The list was empty when they were outside the default
  category of the bank.
- The inspector opens for questions with statistics whose answers contain a "<" sign. Review comments, alternative texts and notes in
  reminders may contain it too.
- Alternative texts and variant values keep amounts such as "$15", and values of variants are written as text, not as HTML.
- "Create variants" is no longer left disabled when an older check of the table finishes last.
- Names with characters such as `&` are shown correctly.
- Layout: the coverage grid shows its colours, Bloom labels and the "General" label have enough contrast, and the button that
  removes a row is large enough for a finger.

## 1.0.1-beta

- Security: the live preview of the Variant Studio writes the values of a table as plain text. Quotes in a value can no
  longer add attributes to the previewed question.
- The review bulk action is offered only to people who can edit questions. For others it was shown but refused.
