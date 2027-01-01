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
 * Bulk actions from the question bank list: outcomes, reviewer and retirement.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- page_helper::setup_bank_page() calls require_login() with the bank module.
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use qbank_academictoolkit\local\page_helper;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\review_manager;

$cmid = required_param('cmid', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
if (!in_array($action, ['outcomes', 'review', 'retire'], true)) {
    throw new moodle_exception('invalidaction', 'error');
}
$url = new moodle_url('/question/bank/academictoolkit/bulk.php', ['cmid' => $cmid, 'action' => $action]);
[$cm, $context] = page_helper::setup_bank_page($cmid, $url, get_string('bulk' . $action, 'qbank_academictoolkit'));
$returnurl = $returnurl ? new moodle_url($returnurl) : new moodle_url('/question/edit.php', ['cmid' => $cmid]);

// Selected questions come as q<ID> fields from the bank list, or as a list once the form is shown.
$questionids = [];
$selected = optional_param('selected', '', PARAM_SEQUENCE);
if ($selected !== '') {
    $questionids = array_map('intval', explode(',', $selected));
} else {
    foreach ((array)data_submitted() as $key => $value) {
        if (preg_match('!^q([0-9]+)$!', $key, $m)) {
            $questionids[] = (int)$m[1];
        }
    }
}
if (!$questionids) {
    redirect($returnurl, get_string('nothingselected', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_WARNING);
}
[$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED);
$params['contextid'] = $context->id;
$questions = $DB->get_records_sql("SELECT q.id, q.name, q.createdby, qv.questionbankentryid, qc.contextid, qc.id AS category
                                     FROM {question} q
                                     JOIN {question_versions} qv ON qv.questionid = q.id
                                     JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                     JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                    WHERE q.id $insql AND qc.contextid = :contextid", $params);
if (!$questions) {
    redirect($returnurl, get_string('nothingselected', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_WARNING);
}
foreach ($questions as $question) {
    question_require_capability_on($question, 'view');
}
$entryids = array_map(fn($q) => (int)$q->questionbankentryid, $questions);

if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
    switch ($action) {
        case 'outcomes':
            foreach ($questions as $question) {
                question_require_capability_on($question, 'edit');
            }
            $code = optional_param('outcomecode', '', PARAM_RAW);
            $bloom = optional_param('bloomlevel', -1, PARAM_INT);
            $count = coverage_manager::assign(
                $context,
                $entryids,
                optional_param('changeoutcome', 0, PARAM_BOOL) ? $code : null,
                $bloom >= 0 ? $bloom : null
            );
            $message = toolkit::count_string('outcomesassigned', $count);
            break;
        case 'review':
            foreach ($questions as $question) {
                question_require_capability_on($question, 'edit');
            }
            $reviewer = required_param('reviewerid', PARAM_INT);
            $count = review_manager::assign_reviewer($entryids, $reviewer, $context);
            $message = toolkit::count_string('reviewerassigned', $count);
            break;
        default:
            $count = review_manager::retire(array_keys($questions), $context);
            $message = toolkit::count_string('retired', $count);
    }
    redirect($returnurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$profile = profile_manager::get_profile($context);
$reviewers = $action === 'review' ? review_manager::reviewer_menu($context) : [];
$templatecontext = [
    'action' => $action,
    'actionurl' => $url->out(false),
    'returnurl' => $returnurl->out_as_local_url(false),
    'cancelurl' => $returnurl->out(false),
    'sesskey' => sesskey(),
    'selected' => implode(',', array_keys($questions)),
    'count' => count($questions),
    'selectedlabel' => toolkit::count_string('bulkselected', count($questions)),
    'questions' => array_values(array_map(
        fn($q) => ['name' => format_string($q->name, true, ['escape' => false])],
        array_slice($questions, 0, 20)
    )),
    'more' => max(0, count($questions) - 20),
    'isoutcomes' => $action === 'outcomes',
    'isreview' => $action === 'review',
    'isretire' => $action === 'retire',
    'outcomes' => array_map(
        fn($code, $desc) => ['code' => $code, 'description' => $desc],
        array_keys($profile->outcomes),
        $profile->outcomes
    ),
    'blooms' => array_map(fn($l) => ['level' => $l, 'name' => toolkit::bloom_name($l)], toolkit::BLOOM_LEVELS),
    'reviewers' => array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys($reviewers), $reviewers),
    'poolname' => get_string('revisionpool', 'qbank_academictoolkit'),
];

echo $OUTPUT->header();
echo page_helper::bank_navigation($returnurl);
echo page_helper::page_header(
    $cm,
    $context,
    'bulk',
    get_string('bulk' . $action, 'qbank_academictoolkit'),
    get_string('bulk' . $action . '_intro', 'qbank_academictoolkit'),
    'i/edit',
    false
);
echo $OUTPUT->render_from_template('qbank_academictoolkit/bulk_form', $templatecontext);
echo $OUTPUT->footer();
