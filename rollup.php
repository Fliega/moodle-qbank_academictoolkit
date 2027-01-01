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
 * Department readiness dashboard for a course category.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use qbank_academictoolkit\event\rollup_viewed;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\rollup_manager;

$categoryid = required_param('categoryid', PARAM_INT);
$onlybelow = optional_param('below', 0, PARAM_BOOL);

// First of all: after an ended login, a category that is hidden from visitors would show an error instead of the login page.
require_login();
$category = core_course_category::get($categoryid);
$context = context_coursecat::instance($categoryid);
\core_question\local\bank\helper::require_plugin_enabled('qbank_academictoolkit');
require_capability('qbank/academictoolkit:viewdepartmentrollup', $context);

$url = new moodle_url('/question/bank/academictoolkit/rollup.php', ['categoryid' => $categoryid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('rollup', 'qbank_academictoolkit'));
$PAGE->set_heading($category->get_formatted_name());
$PAGE->add_body_class('qbat-page');

if (optional_param('remind', 0, PARAM_BOOL) && confirm_sesskey()) {
    $courseids = optional_param_array('courseids', [], PARAM_INT);
    if (!$courseids) {
        redirect(
            $url,
            get_string('nothingselected', 'qbank_academictoolkit'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    $note = core_text::substr(optional_param('note', '', PARAM_RAW_TRIMMED), 0, 1000);
    $sent = rollup_manager::send_reminders($context, $courseids, $note);
    redirect(
        $url,
        toolkit::count_string('remindersent', $sent),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$data = rollup_manager::courses($context);
$courses = $data['courses'];
if ($onlybelow) {
    $courses = array_values(array_filter($courses, fn($c) => $c['below']));
}
rollup_viewed::fire(['context' => $context]);

echo $OUTPUT->header();
echo \qbank_academictoolkit\local\page_helper::plain_header(
    get_string('rollup', 'qbank_academictoolkit'),
    get_string('rollup_intro', 'qbank_academictoolkit'),
    'i/report'
);
echo $OUTPUT->render_from_template('qbank_academictoolkit/rollup', [
    'totals' => $data['totals'],
    'courses' => $courses,
    'hascourses' => !empty($courses),
    'onlybelow' => $onlybelow,
    'toggleurl' => (new moodle_url($url, ['below' => $onlybelow ? 0 : 1]))->out(false),
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'limit' => rollup_manager::MAX_COURSES,
    'atlimit' => count($data['courses']) >= rollup_manager::MAX_COURSES,
]);
echo $OUTPUT->footer();
