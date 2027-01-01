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
 * Academic Toolkit pages of a question bank: overview, coverage, assembler, import and settings.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- page_helper::setup_bank_page() calls require_login() with the bank module.
require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use qbank_academictoolkit\event\toolkit_viewed;
use qbank_academictoolkit\form\bank_settings_form;
use qbank_academictoolkit\form\import_form;
use qbank_academictoolkit\local\page_helper;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\blueprint_assembler;
use qbank_academictoolkit\manager\coverage_manager;
use qbank_academictoolkit\manager\import_manager;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\rollup_manager;

$cmid = required_param('cmid', PARAM_INT);
$view = optional_param('view', 'overview', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
if (!in_array($view, ['overview', 'coverage', 'assembler', 'import', 'settings'], true)) {
    $view = 'overview';
}

$url = new moodle_url('/question/bank/academictoolkit/toolkit.php', ['cmid' => $cmid, 'view' => $view]);
[$cm, $context] = page_helper::setup_bank_page($cmid, $url, get_string('view' . $view, 'qbank_academictoolkit'));
$profile = profile_manager::get_profile($context);
$output = $PAGE->get_renderer('qbank_academictoolkit');

// Coverage: remember the cell a new question should be tagged with, then go to the bank.
if ($view === 'coverage' && $action === 'pretag' && confirm_sesskey()) {
    require_capability('moodle/question:add', $context);
    $code = toolkit::clean_outcome_code(required_param('code', PARAM_RAW));
    $bloom = optional_param('bloom', 0, PARAM_INT);
    $SESSION->qbank_academictoolkit_pretag = (object)['contextid' => (int)$context->id, 'code' => $code,
        'bloom' => in_array($bloom, toolkit::BLOOM_LEVELS, true) ? $bloom : 0, 'expires' => time() + HOURSECS];
    redirect(
        new moodle_url('/question/edit.php', ['cmid' => $cmid]),
        get_string('pretagnotice', 'qbank_academictoolkit', ['code' => $code, 'bloom' => toolkit::bloom_name($bloom)]),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

// Assembler actions.
if ($view === 'assembler') {
    require_capability('qbank/academictoolkit:manageblueprints', $context);
}
$draft = null;
if ($view === 'assembler' && $action !== '') {
    require_sesskey();
    if ($action === 'delete') {
        blueprint_assembler::delete($context, required_param('blueprintid', PARAM_INT));
        redirect($url, get_string('blueprintdeleted', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $rules = json_decode(required_param('rules', PARAM_RAW), true);
    [$clean, $errors] = blueprint_assembler::clean_rules(is_array($rules) ? $rules : [], $context);
    // Shown again when the server refuses the blueprint, so that nothing has to be typed twice.
    $draft = ['name' => optional_param('name', '', PARAM_RAW_TRIMMED), 'blueprintid' => optional_param('blueprintid', 0, PARAM_INT),
        'quizcmid' => optional_param('quizcmid', 0, PARAM_INT), 'rules' => $clean];
    $count = null;
    $problem = $errors ? $errors[0]['message'] : '';
    try {
        if (!$errors && $action === 'save') {
            blueprint_assembler::save($context, $draft['blueprintid'], $draft['name'], $clean);
        } else if (!$errors && $action === 'assemble') {
            $count = blueprint_assembler::assemble($clean, $context, $draft['quizcmid']);
        }
    } catch (dml_missing_record_exception $e) {
        // Somebody else has deleted the blueprint or the quiz. The next attempt saves a new blueprint.
        $problem = $e->getMessage();
        $draft['blueprintid'] = $action === 'save' ? 0 : $draft['blueprintid'];
    } catch (moodle_exception $e) {
        $problem = $e->getMessage();
    }
    if ($problem !== '') {
        \core\notification::error($problem);
    } else if ($action === 'save') {
        redirect($url, get_string('blueprintsaved', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
    } else if ($action === 'assemble') {
        redirect(
            new moodle_url('/mod/quiz/edit.php', ['cmid' => $draft['quizcmid']]),
            toolkit::count_string('assembled', (int)$count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

// Settings form.
$settingsform = null;
if ($view === 'settings') {
    require_capability('qbank/academictoolkit:configurebank', $context);
    $canlock = has_capability('moodle/site:config', context_system::instance());
    $settingsform = new bank_settings_form($url->out(false), ['locked' => $profile->locked && !$canlock,
        'policyname' => $profile->policyname, 'canlock' => $canlock]);
    if ($settingsform->is_cancelled()) {
        redirect(new moodle_url($url, ['view' => 'overview']));
    } else if ($data = $settingsform->get_data()) {
        if ($canlock) {
            profile_manager::set_admin_lock($context, !empty($data->lockedbyadmin));
            profile_manager::purge($context->id);
        }
        [$outcomes] = bank_settings_form::parse_outcomes($data->outcomes ?? '');
        profile_manager::save_bank_settings($context, $data->purpose ?? $profile->purpose, (array)$data, $outcomes);
        \qbank_academictoolkit\task\lint_bank_task::queue((int)$context->id);
        redirect($url, get_string('settingssaved', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $stored = profile_manager::stored_config($context);
    $settingsform->set_data(['cmid' => $cmid, 'purpose' => $profile->purpose,
        'outcomes' => bank_settings_form::format_outcomes($stored['outcomes'] ?? []),
        'lockedbyadmin' => (int)$DB->get_field(
            'qbank_academictoolkit_bank_profile',
            'lockedbyadmin',
            ['contextid' => $context->id]
        )]
        + $profile->thresholds);
}

// Import: upload, preview, confirm.
$importform = null;
$importpreview = null;
if ($view === 'import') {
    require_capability('moodle/question:add', $context);
    $categories = [];
    foreach (
        $DB->get_records_select(
            'question_categories',
            'contextid = ? AND parent <> 0',
            [$context->id],
            'parent, sortorder, name'
        ) as $category
    ) {
        $categories[$category->id] = format_string($category->name);
    }
    $importform = new import_form($url->out(false), ['categories' => $categories]);
    $importform->set_data(['cmid' => $cmid]);
    if ($action === 'confirm' && confirm_sesskey()) {
        $draftid = required_param('draftid', PARAM_INT);
        $format = required_param('format', PARAM_ALPHA);
        $category = $DB->get_record('question_categories', ['id' => required_param('categoryid', PARAM_INT),
            'contextid' => $context->id], '*', MUST_EXIST);
        $fs = get_file_storage();
        $files = $fs->get_area_files(context_user::instance($USER->id)->id, 'user', 'draft', $draftid, 'id DESC', false);
        $file = reset($files);
        if (!$file) {
            redirect($url, get_string('errorimportempty', 'qbank_academictoolkit'), null, \core\output\notification::NOTIFY_ERROR);
        }
        $path = $file->copy_content_to_temp('qbank_academictoolkit');
        try {
            $ids = import_manager::import($path, $format, $category, $context);
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        } finally {
            @unlink($path);
        }
        redirect(
            new moodle_url('/question/edit.php', ['cmid' => $cmid]),
            toolkit::count_string('imported', count($ids)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } else if ($data = $importform->get_data()) {
        $path = make_request_directory() . '/import';
        $importform->save_file('importfile', $path, true);
        try {
            $items = import_manager::preview($path, $data->format, $context);
            $importpreview = [
                'items' => $items,
                'count' => count($items),
                'confirmlabel' => toolkit::count_string('importconfirm', count($items)),
                'errors' => count(array_filter($items, fn($i) => $i['status'] === toolkit::LINT_ERROR)),
                'duplicates' => count(array_filter($items, fn($i) => !empty($i['duplicates']))),
                'draftid' => (int)$data->importfile,
                'format' => $data->format,
                'categoryid' => (int)$data->categoryid,
                'cmid' => $cmid,
                'sesskey' => sesskey(),
                'actionurl' => $url->out(false),
            ];
        } catch (moodle_exception $e) {
            \core\notification::error($e->getMessage());
        }
    }
}

toolkit_viewed::fire(['context' => $context, 'other' => ['view' => $view]]);

echo $OUTPUT->header();
echo page_helper::bank_navigation($url);
$views = page_helper::available_views($context);
echo page_helper::page_header(
    $cm,
    $context,
    $view,
    get_string('view' . $view, 'qbank_academictoolkit'),
    get_string('view' . $view . '_intro', 'qbank_academictoolkit'),
    page_helper::VIEWS[$view][1]
);

switch ($view) {
    case 'overview':
        $summary = rollup_manager::bank_summary($context);
        $showpsycho = in_array('psychometrics', $profile->features, true);
        $toolkiturl = fn(string $target) => (new moodle_url($url, ['view' => $target]))->out(false);
        $icon = fn(string $pix) => $OUTPUT->pix_icon($pix, '');
        // Next steps: the problems first, then the main tasks this bank's purpose offers.
        $steps = [];
        if ($summary['linterrors'] > 0) {
            $steps[] = ['key' => 'linterrors', 'count' => $summary['linterrors'], 'style' => 'danger', 'pix' => 'i/warning',
                'url' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatlint' => [toolkit::LINT_ERROR]])->out(false)];
        }
        if (in_array('review', $profile->features, true) && $summary['drafts'] > 0) {
            $steps[] = ['key' => 'review', 'count' => $summary['drafts'], 'style' => 'info', 'pix' => 't/approve',
                'url' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatreview' => ['all']])->out(false)];
        }
        if ($showpsycho && $summary['triage'] > 0) {
            $steps[] = ['key' => 'triage', 'count' => $summary['triage'], 'style' => 'warning', 'pix' => 'i/flagged',
                'url' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatexposure' => ['triage']])->out(false)];
        }
        if (in_array('coverage', $views, true)) {
            $steps[] = ['key' => 'coverage', 'style' => 'primary', 'pix' => 'i/report', 'a' => $summary['locoverage'],
                'url' => $toolkiturl('coverage')];
        }
        if (in_array('assembler', $views, true)) {
            $steps[] = ['key' => 'assembler', 'style' => 'primary', 'pix' => 'i/grades', 'url' => $toolkiturl('assembler')];
        }
        if (in_array('import', $views, true)) {
            $steps[] = ['key' => 'import', 'style' => 'secondary', 'pix' => 'i/upload', 'url' => $toolkiturl('import')];
        }
        $steps = array_map(fn($s) => [
            'title' => get_string('next_' . $s['key'], 'qbank_academictoolkit'),
            'description' => get_string('next_' . $s['key'] . '_desc', 'qbank_academictoolkit', $s['a'] ?? null),
            'count' => $s['count'] ?? 0,
            'hascount' => isset($s['count']),
            'style' => $s['style'],
            'icon' => $icon($s['pix']),
            'url' => $s['url'],
        ], $steps);
        echo $output->render_from_template('qbank_academictoolkit/overview', $summary + [
            'purposedesc' => get_string('purpose_' . $profile->purpose . '_desc', 'qbank_academictoolkit'),
            'features' => array_map(
                fn($f) => ['name' => get_string('feature_' . $f, 'qbank_academictoolkit')],
                $profile->features
            ),
            'linterrorurl' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatlint' => [toolkit::LINT_ERROR]])
                ->out(false),
            'triageurl' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatexposure' => ['triage']])->out(false),
            'reviewurl' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatreview' => ['all']])->out(false),
            'showpsycho' => $showpsycho,
            'steps' => $steps,
            'hassteps' => !empty($steps),
            'settingsurl' => in_array('settings', $views, true) ? $toolkiturl('settings') : '',
        ]);
        break;

    case 'coverage':
        $matrix = coverage_manager::matrix($context);
        $canadd = has_capability('moodle/question:add', $context);
        foreach ($matrix['rows'] as &$row) {
            foreach ($row['cells'] as &$cell) {
                $cell['filterurl'] = page_helper::filtered_bank_url(
                    $cmid,
                    $context->id,
                    ['qbatoutcome' => [$row['code']], 'qbatbloom' => [$cell['bloom']]]
                )->out(false);
                $cell['pretagurl'] = $canadd ? (new moodle_url($url, ['action' => 'pretag', 'code' => $row['code'],
                    'bloom' => $cell['bloom'], 'sesskey' => sesskey()]))->out(false) : '';
            }
        }
        unset($row, $cell);
        echo $output->render_from_template('qbank_academictoolkit/coverage_matrix', $matrix + [
            'blooms' => array_map(fn($l) => ['name' => toolkit::bloom_name($l), 'level' => $l], toolkit::BLOOM_LEVELS),
            'hasrows' => !empty($matrix['rows']),
            'untaggedurl' => page_helper::filtered_bank_url($cmid, $context->id, ['qbatoutcome' => ['-']])->out(false),
            'csvurl' => (new moodle_url('/question/bank/academictoolkit/export.php', ['cmid' => $cmid, 'format' => 'csv']))
                ->out(false),
            'pdfurl' => (new moodle_url('/question/bank/academictoolkit/export.php', ['cmid' => $cmid, 'format' => 'pdf']))
                ->out(false),
            'settingsurl' => (new moodle_url($url, ['view' => 'settings']))->out(false),
        ]);
        break;

    case 'assembler':
        echo $output->render_from_template(
            'qbank_academictoolkit/assembler',
            \qbank_academictoolkit\output\assembler_page::export($context, $cmid, $url, $draft)
        );
        break;

    case 'import':
        if ($importpreview) {
            echo $output->render_from_template('qbank_academictoolkit/import_preview', $importpreview);
        } else {
            echo html_writer::start_div('qbat-panel');
            echo html_writer::tag('p', get_string('importintro', 'qbank_academictoolkit'), ['class' => 'text-body-secondary']);
            $importform->display();
            echo html_writer::end_div();
        }
        break;

    case 'settings':
        echo html_writer::start_div('qbat-panel');
        $settingsform->display();
        echo html_writer::end_div();
        break;
}

echo $OUTPUT->footer();
