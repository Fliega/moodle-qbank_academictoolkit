<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Creates the course, people and question banks for the trial that docs/TEST_PLAN.md describes. For test sites only.
 *
 * php question/bank/academictoolkit/tests/real/seed.php --password='...' [--questions=2000] [--students=60]
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\profile_manager;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options] = cli_get_params(['password' => '', 'questions' => 2000, 'students' => 60]);
if (empty($CFG->debugdeveloper)) {
    cli_error('This script creates people and courses. It only runs on a test site with developer debugging.');
}
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the trial: --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'QBAT'])) {
    cli_error('The course QBAT exists already. Delete it first.');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$questions = $generator->get_plugin_generator('core_question');
$category = $generator->create_category(['name' => 'Medicine & Health']);
$course = $generator->create_course(['shortname' => 'QBAT', 'fullname' => 'Statistics A & B', 'category' => $category->id]);
$other = $generator->create_course(['shortname' => 'QBAT2', 'fullname' => 'Another course', 'category' => $category->id]);

// People: an author, a reviewer without editing rights, somebody of another course and learners.
$people = [
    'qb_author' => ['Aura', "O'Hara", 'editingteacher', $course],
    'qb_reviewer' => ['<b>Rene</b>', 'Reviewer', 'teacher', $course],
    'qb_foreign' => ['Fran', 'Foreign', 'editingteacher', $other],
];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $people['qb_s' . $i] = [['Zoë', 'Łukasz', 'محمد', '王', 'Jürgen'][$i % 5], 'Learner ' . $i, 'student', $course];
}
$ids = [];
foreach ($people as $username => [$firstname, $lastname, $role, $where]) {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $firstname, 'lastname' => $lastname,
        'password' => hash_internal_user_password($options['password']),
    ]);
    $generator->enrol_user($user->id, $where->id, $role);
    $ids[$username] = (int)$user->id;
}

// The large bank: 20 categories, every tenth question has a gap text with sub-questions of its own.
\core\session\manager::set_user($DB->get_record('user', ['id' => $ids['qb_author']]));
$bank = $generator->create_module('qbank', ['course' => $course->id, 'name' => 'Shared bank A & B']);
$context = context_module::instance($bank->cmid);
$categories = [];
for ($i = 1; $i <= 20; $i++) {
    $categories[] = $questions->create_question_category(['contextid' => $context->id, 'name' => "Topic $i: p<0.05"])->id;
}
$words = ['mean', 'median', 'variance', 'sample', 'population', 'error', 'power', 'significance', 'slope', 'interval'];
$created = [];
for ($i = 1; $i <= (int)$options['questions']; $i++) {
    $text = "<p>Question $i: what does the {$words[$i % 10]} say about the {$words[intdiv($i, 10) % 10]} of group $i "
        . 'when p&lt;0.05 and n&lt;30?</p>' . ($i % 25 === 0 ? '<p><img src="https://example.com/plot.png"></p>' : '');
    $data = ['category' => $categories[$i % 20], 'name' => "Q$i: p<0.05 & n<30"];
    if ($i % 10 === 0) {
        $created[] = $questions->create_question('multianswer', 'twosubq', $data);
        continue;
    }
    $type = ['multichoice', 'shortanswer', 'essay', 'truefalse'][$i % 4];
    $which = $type === 'multichoice' ? 'one_of_four' : null;
    $created[] = $questions->create_question($type, $which, $data + ['questiontext' => ['text' => $text, 'format' => FORMAT_HTML]]);
}

// Purpose, outcomes and levels.
$outcomes = [];
for ($i = 1; $i <= 12; $i++) {
    $outcomes["LO$i"] = "Outcome $i: explain p<0.05 & more";
}
$thresholds = (array)profile_manager::get_profile($context)->thresholds;
profile_manager::save_bank_settings($context, profile_manager::PURPOSE_FULL, $thresholds, $outcomes);
foreach (array_chunk($created, 50) as $number => $chunk) {
    [$insql, $params] = $DB->get_in_or_equal(array_column($chunk, 'id'));
    $entries = $DB->get_fieldset_select('question_versions', 'questionbankentryid', "questionid $insql", $params);
    $entries = array_map('intval', $entries);
    coverage_manager::assign($context, $entries, 'LO' . ($number % 13 + 1), $number % 6 + 1);
}

// A second bank with rights of its own, and a quiz that everybody has finished.
$second = $generator->create_module('qbank', ['course' => $course->id, 'name' => 'Second bank']);
$secondcategory = $questions->create_question_category(['contextid' => context_module::instance($second->cmid)->id]);
for ($i = 1; $i <= 100; $i++) {
    $questions->create_question('truefalse', null, ['category' => $secondcategory->id, 'name' => "Second $i"]);
}
$quiz = $generator->create_module('quiz', [
    'course' => $course->id, 'name' => 'Midterm', 'questionsperpage' => 0, 'grade' => 10, 'sumgrades' => 10,
    'timeclose' => time() - HOURSECS,
]);
$choices = array_values(array_filter($created, fn($q) => $q->qtype === 'multichoice'));
for ($i = 0; $i < 8; $i++) {
    quiz_add_quiz_question($choices[$i]->id, $quiz);
}
\mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
$quizgenerator = $generator->get_plugin_generator('mod_quiz');
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $answers = [];
    for ($slot = 1; $slot <= 8; $slot++) {
        // Learners with a higher number know more, except in question 8, where it is the other way round.
        $right = $slot === 8 ? $i % 10 < 4 : $i % 10 > $slot;
        $answers[$slot] = $right ? 'One' : ['Two', 'Three', 'Four'][$i % 3];
    }
    \core\session\manager::set_user($DB->get_record('user', ['id' => $ids['qb_s' . $i]]));
    $attempt = $quizgenerator->create_attempt($quiz->id, $ids['qb_s' . $i]);
    $usage = question_engine::load_questions_usage_by_activity((int)$attempt->uniqueid);
    $post = $questions->get_simulated_post_data_for_questions_in_usage($usage, $answers, false);
    $running = \mod_quiz\quiz_attempt::create($attempt->id);
    $running->process_submitted_actions(time(), false, $post);
    if (method_exists($running, 'process_submit')) {
        $running->process_submit(time(), false);
        $running->process_grade_submission(time());
    } else {
        $running->process_finish(time(), false);
    }
}
cli_writeln("Courses {$course->id} and {$other->id}, banks {$bank->cmid} and {$second->cmid}, quiz {$quiz->cmid}.");
