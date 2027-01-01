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
 * Site administration: institutional policy presets and category assignments.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use qbank_academictoolkit\form\policy_assign_form;
use qbank_academictoolkit\form\policy_form;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\policy_manager;
use qbank_academictoolkit\manager\profile_manager;

admin_externalpage_setup('qbank_academictoolkit_policies');
$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/question/bank/academictoolkit/policies.php');

if ($action === 'delete' && $id && confirm_sesskey()) {
    policy_manager::delete_policy($id);
    redirect($url, get_string('policydeleted', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'unassign' && confirm_sesskey()) {
    policy_manager::assign(required_param('categoryid', PARAM_INT), 0, false);
    redirect($url, get_string('policyunassigned', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$policies = policy_manager::get_policies();
$editform = null;
if ($action === 'edit') {
    $editform = new policy_form((new moodle_url($url, ['action' => 'edit'] + ($id ? ['id' => $id] : [])))->out(false));
    if ($editform->is_cancelled()) {
        redirect($url);
    } else if ($data = $editform->get_data()) {
        policy_manager::save_policy($data);
        redirect($url, get_string('policysaved', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($id && isset($policies[$id])) {
        $editform->set_data(array_merge(
            profile_manager::site_defaults(),
            $policies[$id]->config,
            ['id' => $id, 'name' => $policies[$id]->name, 'purpose' => (string)$policies[$id]->purpose]
        ));
    } else {
        $editform->set_data(profile_manager::site_defaults());
    }
}

$menu = array_map(fn($p) => s(toolkit::plain_name($p->name)), $policies);
$assignform = new policy_assign_form($url->out(false), ['policies' => $menu]);
if ($data = $assignform->get_data()) {
    policy_manager::assign((int)$data->categoryid, (int)$data->policyid, !empty($data->locked));
    redirect($url, get_string('policyassigned', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo \qbank_academictoolkit\local\page_helper::plain_header(
    get_string('policies', 'qbank_academictoolkit'),
    get_string('policiesintro', 'qbank_academictoolkit'),
    'i/permissionlock'
);

if ($editform) {
    echo $OUTPUT->heading(get_string($id ? 'policyedit' : 'policyadd', 'qbank_academictoolkit'), 3);
    $editform->display();
    echo $OUTPUT->footer();
    die();
}

$rows = [];
foreach ($policies as $policy) {
    $rows[] = [
        'id' => $policy->id,
        'name' => toolkit::plain_name($policy->name),
        'purpose' => $policy->purpose ? get_string('purpose_' . $policy->purpose, 'qbank_academictoolkit') : '',
        'summary' => implode(', ', array_map(fn($k, $v) => get_string('setting_' . $k, 'qbank_academictoolkit') . ': ' .
            (is_bool($v) ? ($v ? get_string('yes') : get_string('no')) : $v), array_keys($policy->config), $policy->config)),
        'editurl' => (new moodle_url($url, ['action' => 'edit', 'id' => $policy->id]))->out(false),
        'deleteurl' => (new moodle_url($url, ['action' => 'delete', 'id' => $policy->id, 'sesskey' => sesskey()]))->out(false),
    ];
}
$assignments = [];
foreach (policy_manager::get_assignments() as $assignment) {
    $assignments[] = [
        'category' => format_string($assignment->categoryname, true, ['escape' => false]),
        'policy' => toolkit::plain_name($assignment->policyname),
        'locked' => (bool)$assignment->locked,
        'unassignurl' => (new moodle_url($url, ['action' => 'unassign', 'categoryid' => $assignment->coursecategoryid,
            'sesskey' => sesskey()]))->out(false),
    ];
}
echo $OUTPUT->render_from_template('qbank_academictoolkit/policies', [
    'policies' => $rows,
    'haspolicies' => !empty($rows),
    'assignments' => $assignments,
    'hasassignments' => !empty($assignments),
    'addurl' => (new moodle_url($url, ['action' => 'edit']))->out(false),
]);
if ($rows) {
    echo $OUTPUT->heading(get_string('policyassign', 'qbank_academictoolkit'), 3);
    $assignform->display();
}
echo $OUTPUT->footer();
