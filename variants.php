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
 * Variant Studio: mint native question variants from a table of parameter values.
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
use qbank_academictoolkit\manager\variant_cloner;

$cmid = required_param('cmid', PARAM_INT);
$questionid = required_param('id', PARAM_INT);
$url = new moodle_url('/question/bank/academictoolkit/variants.php', ['cmid' => $cmid, 'id' => $questionid]);
[$cm, $context] = page_helper::setup_bank_page(
    $cmid,
    $url,
    get_string('variantstudio', 'qbank_academictoolkit'),
    'qbank/academictoolkit:manageblueprints'
);
require_capability('moodle/question:add', $context);

$question = question_bank::load_question_data($questionid);
if ((int)$question->contextid !== (int)$context->id) {
    throw new moodle_exception('errornotinbank', 'qbank_academictoolkit');
}
question_require_capability_on($question, 'view');
$tokens = variant_cloner::find_tokens($question);
$bankurl = new moodle_url('/question/edit.php', ['cmid' => $cmid]);
$name = format_string($question->name, true, ['escape' => false]);

$draft = [];
if (optional_param('mint', 0, PARAM_BOOL) && confirm_sesskey()) {
    $table = json_decode(required_param('table', PARAM_RAW), true);
    $texts = fn($values): array => array_map(fn($value) => is_scalar($value) ? (string)$value : '', array_values((array)$values));
    $header = $texts($table['header'] ?? []);
    $rows = array_map($texts, array_values((array)($table['rows'] ?? [])));
    try {
        $count = count(variant_cloner::mint($questionid, $header, $rows));
    } catch (moodle_exception $e) {
        // The table is shown again, so that nothing has to be typed twice.
        \core\notification::error($e->getMessage());
        $count = 0;
        $draft = $header === $tokens ? $rows : [];
    }
    if ($count) {
        redirect(
            $bankurl,
            toolkit::count_string('variantsminted', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$PAGE->requires->js_call_amd('qbank_academictoolkit/variant_studio', 'init', ['#qbat-variant-studio']);

echo $OUTPUT->header();
echo page_helper::bank_navigation($bankurl);
echo page_helper::page_header(
    $cm,
    $context,
    'variants',
    get_string('variantstudiofor', 'qbank_academictoolkit', $name),
    get_string('variantstudio_intro', 'qbank_academictoolkit'),
    't/copy',
    false
);
// Answers are shown in the preview so authors see the substituted options too.
$answers = [];
foreach ($question->options->answers ?? [] as $answer) {
    $answers[] = [
        'text' => format_text($answer->answer, $answer->answerformat ?? FORMAT_PLAIN, ['context' => $context]),
        'correct' => (float)$answer->fraction > 0,
    ];
}
$targetcategory = shorten_text(get_string('variantcategory', 'qbank_academictoolkit', $name), 255);

echo $OUTPUT->render_from_template('qbank_academictoolkit/variant_studio', [
    'answers' => $answers,
    'hasanswers' => !empty($answers),
    'targetcategory' => $targetcategory,
    'name' => $name,
    'questiontext' => format_text(
        question_rewrite_question_preview_urls(
            $question->questiontext,
            $question->id,
            $context->id,
            'question',
            'questiontext',
            $question->id,
            $context->id,
            'core_question'
        ),
        $question->questiontextformat,
        ['context' => $context]
    ),
    'tokens' => array_map(fn($t) => ['name' => $t], $tokens),
    'hastokens' => !empty($tokens),
    'tokensjson' => json_encode($tokens),
    'draftjson' => json_encode($draft),
    'maxrows' => (int)(get_config('qbank_academictoolkit', 'maxvariants') ?: variant_cloner::DEFAULT_MAX_ROWS),
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'cancelurl' => $bankurl->out(false),
    'editurl' => (new moodle_url('/question/bank/editquestion/question.php', ['id' => $questionid, 'cmid' => $cmid,
        'returnurl' => $url->out_as_local_url(false)]))->out(false),
]);
echo $OUTPUT->footer();
