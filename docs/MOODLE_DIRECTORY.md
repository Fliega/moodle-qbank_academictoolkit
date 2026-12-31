# Listing for the Moodle Marketplace

## Name

Academic Toolkit: question bank quality and exam blueprints

## Short summary

Question bank plugin for Moodle 5.0 to 5.3: check questions for errors, see difficulty and discrimination, map learning outcomes and Bloom levels, review drafts and build a quiz from an exam blueprint.

## Description

The exam is in three weeks and the shared question bank has 2,000 entries. Five colleagues have written them over the years, two of them have left. Which ones were in the last exam? Which ones did everybody get right? Moodle knows some of this, but not in the place where you choose your questions.

Academic Toolkit puts it there. It adds columns and a few pages to the question bank, for teachers who write exams together and for the people who coordinate them. Students do not see any of it.

**Twenty questions for the exam**

You write down what the exam should contain, as rules. The first one says: learning outcome 2, Bloom level "Apply", five questions, 2 marks each.

Next to the rule you see how many questions fit. It says 3. There are eight on this topic, but five were in an exam that closed 40 days ago, and the toolkit leaves out everything from the last 180 days. Now you know today, not on the evening before, that two questions are missing. You write them, or you shorten the 180 days for this bank.

When all rules are satisfied, one click puts the questions into the quiz.

**While you write a new question**

On saving, the toolkit looks for the small things one no longer sees. The picture has no description. The right answer is twice as long as the wrong ones. The feedback for a wrong answer gives the right one away. An answer contains "always" or "never". It does not know if your question is correct or fair. For that you can send a draft to a colleague, who approves it or returns it with a comment.

If you need the same question with ten different values, fill a table, and you get ten ordinary questions.

**After the exam**

Open the quiz statistics report of Moodle and calculate the statistics. Within an hour or so the figures are in the question bank: how many people solved each question, and whether strong students did better on it than weak ones. Questions that were too easy, too hard or did not separate are collected in a list. You also see how often each wrong answer was chosen. One that nobody ever takes can go.

With 12 participants these figures mean little. Wait for more attempts before you throw a question away.

**Isn't this too much for our weekly quizzes?**

For those, leave the bank on the purpose "General". Then you get the checks, the list of quizzes that use a question, the review and the import with preview, and no more. The purpose "High-stakes exam" adds statistics and exam rules, "Accreditation and outcomes" adds the matrix of outcomes and Bloom levels. Each bank has its own purpose.

Departments get one more page: for all courses of a category it shows how far the question banks are, and managers can send a reminder.

**If you want to get rid of it again**

Uninstall it. All questions, versions, tags and quizzes stay and work. Only what the toolkit has added is gone, such as reviews and Bloom levels. The toolkit does not change the tables of Moodle.

**Shared banks, and what they need**

It is made for the shared question banks that came with Moodle 5.0, so 4.5 is not possible. You need cron and the quiz statistics report, which are part of Moodle, and nothing else. After the installation a task checks all existing questions once. The limits, such as the 180 days, are under Site administration > Plugins > Question bank plugins > Academic Toolkit > Defaults. Then open a bank and choose its purpose above the list.

I have tried it with a bank of 2,000 questions, not with larger ones, and not with Safari or a screen reader.

**Names in the toolkit**

It saves who reviewed a question and with which comment, and who last changed a bank or a set of rules. Results of students appear only as totals. A request for export or deletion is handled through the Privacy API of Moodle. There is no connection to an outside service.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Academic Toolkit. The index card of one example question: what learners chose, facility 58 percent, discrimination 0.09 and so below the limit, four exams, in cool-down, outcome LO3, and the stamp Needs triage.
2. The question bank of a physiology course with extra columns: a check for errors, the use in quizzes, how many people solved a question, how well it separates strong and weak students, and learning outcome with Bloom level.
3. A panel beside the question list shows an error: the picture of a question has no alternative text. The teacher has typed a description and can apply it, approve the question or return it with a comment.
4. Rules for a final exam. The first rule asks for five questions on one learning outcome at the level Apply. A red bar says that only three fit, and a link offers a shorter waiting time with eight questions.
5. A question on blood pressure is opened in the list. A bar beside each answer shows how many of 18 students chose it: half of them took 97 mmHg, a third the right answer, and one answer is marked as chosen by nobody.
6. A grid with four learning outcomes and six Bloom levels. Each cell shows how many questions exist and how many are wanted, in green, yellow or red, and the last column marks outcomes with gaps.

## Tags

question bank, item analysis, exam blueprint, learning outcomes, Bloom taxonomy, question review, quiz statistics, assessment

## Privacy field

The plugin stores who reviewed a question and with which comment, who is assigned as reviewer, and who last changed a bank, blueprint or preset. Question statistics are totals without names. No data is stored about students, no outside service is contacted and AI is not used. The Privacy API supports export and deletion: review entries are removed and other references lose the user.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qbank_academictoolkit
- Documentation: https://github.com/Fliega/moodle-qbank_academictoolkit#readme
- Issue tracker: https://github.com/Fliega/moodle-qbank_academictoolkit/issues
