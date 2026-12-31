# Listing for the Moodle Marketplace

## Name

Academic Toolkit: question bank quality and exam blueprints

## Short summary

Question bank plugin for Moodle 5.0 to 5.3: check questions for errors, see difficulty and discrimination, map learning outcomes and Bloom levels, review drafts and build a quiz from an exam blueprint.

## Description

`Question bank plugin` `question/bank/academictoolkit`

Which questions were in the last exam, and which ones did everybody get right? Academic Toolkit shows it where you choose your questions: in the Moodle question bank. No other plugin is needed.

**Highlights**

- **Check while saving**: missing picture descriptions, answers that give themselves away, unclear links
- **How hard, how good**: how many solved a question and whether strong students did better
- **Every answer**: how often each option was chosen, and which one nobody takes
- **Recently used**: questions from the last exams are left out for as long as you say
- **Exam rules**: "five questions on outcome 2, level Apply": see at once if there are enough, then fill the quiz
- **Gaps**: a grid of learning outcomes and Bloom levels
- **Review by colleagues**: approve a draft or return it with a comment
- **Three purposes**: general, exam or accreditation, so that a small bank stays simple

*Limits: Needs Moodle 5.0 or later. Difficulty figures say little with only a few attempts. Tried with up to 2,000 questions in a bank, not in Safari.*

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
