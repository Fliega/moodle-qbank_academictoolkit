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

namespace qbank_academictoolkit\external;

use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\entry_meta;
use qbank_academictoolkit\manager\profile_manager;
use qbank_academictoolkit\manager\psychometric_sync;
use qbank_academictoolkit\manager\usage_radar;
use qbank_academictoolkit\manager\linter_engine;
use qbank_academictoolkit\manager\review_manager;
use qbank_academictoolkit\columns\linter_status_column;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Shared code of the question related external functions.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_helper {
    /**
     * Load a question and check that the user may see it in the toolkit.
     *
     * The caller has already called validate_context() on the returned context.
     *
     * @param int $questionid
     * @return array [question data, context]
     */
    public static function load(int $questionid): array {
        $data = \question_bank::load_question_data($questionid);
        $context = \context::instance_by_id((int)$data->contextid);
        return [$data, $context];
    }

    /**
     * Capability checks after validate_context().
     *
     * @param \stdClass $data
     * @param \context $context
     */
    public static function require_view(\stdClass $data, \context $context): void {
        require_capability('qbank/academictoolkit:view', $context);
        question_require_capability_on($data, 'view');
    }

    /**
     * Inspector report of a question: findings, fix availability and review history.
     *
     * @param \stdClass $data question data
     * @param \context $context
     * @param \stdClass|null $meta fresh metadata, linted now when null
     * @return array
     */
    public static function report(\stdClass $data, \context $context, ?\stdClass $meta = null): array {
        global $DB;
        $meta ??= linter_engine::lint_and_store((int)$data->id);
        $issues = entry_meta::issues($meta);
        $images = linter_engine::find_images((string)$data->questiontext);
        $latest = (int)$DB->get_field('question_versions', 'MAX(version)', ['questionbankentryid' => $data->questionbankentryid]);
        $canedit = question_has_capability_on($data, 'edit');
        $canfix = $canedit && $latest === (int)$data->version
            && !$DB->record_exists('question_attempts', ['questionid' => $data->id]);

        $list = [];
        foreach ($issues as $issue) {
            $src = '';
            if ($issue['fix'] === 'alttext' && isset($images[$issue['index']])) {
                $src = $images[$issue['index']]['src'];
            }
            $list[] = [
                'code' => $issue['code'],
                'severity' => $issue['severity'],
                'style' => $issue['severity'] === linter_engine::SEVERITY_ERROR ? 'danger' : 'warning',
                'severitylabel' => get_string('severity' . $issue['severity'], toolkit::COMPONENT),
                'message' => linter_engine::message($issue),
                'fix' => $canfix ? (string)$issue['fix'] : '',
                'index' => (int)$issue['index'],
                'src' => $src,
            ];
        }
        $history = [];
        foreach (review_manager::history((int)$data->questionbankentryid) as $row) {
            $user = $row->userid ? \core_user::get_user((int)$row->userid) : null;
            $history[] = [
                'decision' => get_string('decision' . $row->decision, toolkit::COMPONENT),
                'comment' => (string)$row->reviewcomment,
                'user' => $user ? fullname($user) : get_string('automatic', toolkit::COMPONENT),
                'time' => userdate((int)$row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            ];
        }
        $badge = linter_status_column::badge_context((int)$data->id, $meta->lintstatus, $meta->lintissuesjson);
        return array_merge([
            'questionid' => (int)$data->id,
            'name' => format_string($data->name, true, ['context' => $context, 'escape' => false]),
            'version' => (int)$data->version,
            'status' => (string)$data->status,
            'isdraft' => $data->status === \core_question\local\bank\question_version_status::QUESTION_STATUS_DRAFT,
            'lintstatus' => $meta->lintstatus,
            'badgelabel' => $badge['label'],
            'badgestyle' => $badge['style'],
            'issues' => $list,
            'canfix' => $canfix,
            'canapprove' => has_capability('qbank/academictoolkit:approveitems', $context),
            'history' => $history,
            'editurl' => $canedit ? (new \moodle_url(
                '/question/bank/editquestion/question.php',
                ['id' => $data->id, 'cmid' => $context->instanceid]
            ))->out(false) : '',
        ], self::classification($data, $context, $meta, $canedit), self::statistics($data));
    }

    /**
     * Outcome and Bloom data of the inspector.
     *
     * @param \stdClass $data question data
     * @param \context $context
     * @param \stdClass $meta entry metadata
     * @param bool $canedit
     * @return array
     */
    protected static function classification(\stdClass $data, \context $context, \stdClass $meta, bool $canedit): array {
        $current = (string)($meta->outcomecode ?? '');
        $outcomes = [];
        foreach (profile_manager::get_profile($context)->outcomes as $code => $description) {
            $description = toolkit::keep_less_than(
                (string)$description,
                fn(string $text): string => format_string($text, true, ['escape' => false])
            );
            $outcomes[] = ['code' => (string)$code, 'description' => $description, 'selected' => (string)$code === $current];
        }
        if ($current !== '' && !in_array($current, array_column($outcomes, 'code'), true)) {
            // Codes imported or set before the bank list changed stay selectable.
            $outcomes[] = ['code' => $current, 'description' => '', 'selected' => true];
        }
        $blooms = [];
        foreach (toolkit::BLOOM_LEVELS as $level) {
            $blooms[] = ['level' => $level, 'name' => toolkit::bloom_name($level),
                'selected' => (int)($meta->bloomlevel ?? 0) === $level];
        }
        return [
            'outcomecode' => $current,
            'outcomes' => $outcomes,
            'blooms' => $blooms,
            'canclassify' => $canedit,
        ];
    }

    /**
     * Usage and item statistics of the inspector.
     *
     * @param \stdClass $data question data
     * @return array
     */
    protected static function statistics(\stdClass $data): array {
        $entryid = (int)$data->questionbankentryid;
        $usage = usage_radar::counts([$entryid])[$entryid] ?? ['quizzes' => 0, 'live' => 0];
        $stats = psychometric_sync::get_many([$entryid])[$entryid] ?? null;
        $distractors = $stats && $stats->distractorjson ? (array)json_decode($stats->distractorjson, true) : [];
        $options = [];
        if ($distractors) {
            $figures = psychometric_sync::answer_figures($distractors, $data->options->answers ?? []);
            foreach ($data->options->answers ?? [] as $id => $answer) {
                $plain = html_to_text((string)$answer->answer, 0, false);
                $pct = (float)$figures[$id]['pct'];
                $correct = (float)$answer->fraction > 0;
                $options[] = [
                    'label' => shorten_text($plain, 60),
                    'haspct' => $figures[$id]['known'],
                    'pct' => $pct,
                    'width' => (int)round($pct),
                    'correct' => $correct,
                    'dead' => $figures[$id]['known'] && !$correct && $pct == 0.0,
                ];
            }
        }
        $hasstats = $stats && (int)$stats->attemptcount > 0;
        return [
            'quizzes' => (int)$usage['quizzes'],
            'usagelabel' => toolkit::usage_label((int)$usage['quizzes']),
            'live' => (int)$usage['live'],
            'livelabel' => toolkit::count_string('liveattempts', (int)$usage['live']),
            'hasstats' => (bool)$hasstats,
            'attempts' => $stats ? (int)$stats->attemptcount : 0,
            'facility' => $hasstats && $stats->facilityindex !== null ? format_float((float)$stats->facilityindex, 0) . ' %' : '',
            'discrimination' => $hasstats && $stats->discriminationindex !== null
                ? format_float((float)$stats->discriminationindex, 2) : '',
            'options' => $options,
            'hasoptions' => !empty($options),
        ];
    }

    /**
     * Return structure of report().
     *
     * @return \core_external\external_single_structure
     */
    public static function report_returns(): \core_external\external_single_structure {
        return new \core_external\external_single_structure([
            'questionid' => new \core_external\external_value(PARAM_INT, 'Question id'),
            'name' => new \core_external\external_value(PARAM_RAW, 'Question name, plain text'),
            'version' => new \core_external\external_value(PARAM_INT, 'Version number'),
            'status' => new \core_external\external_value(PARAM_ALPHA, 'Core version status'),
            'isdraft' => new \core_external\external_value(PARAM_BOOL, 'Whether the version is a draft'),
            'lintstatus' => new \core_external\external_value(PARAM_INT, '0 unchecked, 1 pass, 2 warning, 3 error'),
            'badgelabel' => new \core_external\external_value(PARAM_TEXT, 'Badge label'),
            'badgestyle' => new \core_external\external_value(PARAM_ALPHA, 'Badge colour'),
            'issues' => new \core_external\external_multiple_structure(new \core_external\external_single_structure([
                'code' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'Rule code'),
                'severity' => new \core_external\external_value(PARAM_ALPHA, 'error or warning'),
                'style' => new \core_external\external_value(PARAM_ALPHA, 'Badge colour'),
                'severitylabel' => new \core_external\external_value(PARAM_TEXT, 'Localised severity'),
                'message' => new \core_external\external_value(PARAM_RAW, 'Localised message, plain text'),
                'fix' => new \core_external\external_value(PARAM_ALPHA, 'Available quick fix, empty for none'),
                'index' => new \core_external\external_value(PARAM_INT, 'Element index for the fix'),
                'src' => new \core_external\external_value(PARAM_RAW, 'Image source for alt text fixes'),
            ])),
            'canfix' => new \core_external\external_value(PARAM_BOOL, 'Quick fixes possible'),
            'canapprove' => new \core_external\external_value(PARAM_BOOL, 'User may approve or return'),
            'history' => new \core_external\external_multiple_structure(new \core_external\external_single_structure([
                'decision' => new \core_external\external_value(PARAM_TEXT, 'Decision'),
                'comment' => new \core_external\external_value(PARAM_RAW, 'Comment, plain text'),
                'user' => new \core_external\external_value(PARAM_RAW, 'Reviewer, plain text'),
                'time' => new \core_external\external_value(PARAM_TEXT, 'Formatted time'),
            ])),
            'editurl' => new \core_external\external_value(PARAM_URL, 'Question editor URL, empty without permission'),
            'outcomecode' => new \core_external\external_value(PARAM_TEXT, 'Current outcome code, empty for none'),
            'outcomes' => new \core_external\external_multiple_structure(new \core_external\external_single_structure([
                'code' => new \core_external\external_value(PARAM_TEXT, 'Outcome code'),
                'description' => new \core_external\external_value(PARAM_RAW, 'Outcome description, plain text'),
                'selected' => new \core_external\external_value(PARAM_BOOL, 'Assigned to this question'),
            ])),
            'blooms' => new \core_external\external_multiple_structure(new \core_external\external_single_structure([
                'level' => new \core_external\external_value(PARAM_INT, 'Bloom level'),
                'name' => new \core_external\external_value(PARAM_TEXT, 'Level name'),
                'selected' => new \core_external\external_value(PARAM_BOOL, 'Assigned to this question'),
            ])),
            'canclassify' => new \core_external\external_value(PARAM_BOOL, 'User may change outcome and level'),
            'quizzes' => new \core_external\external_value(PARAM_INT, 'Quizzes using the question'),
            'usagelabel' => new \core_external\external_value(PARAM_TEXT, 'Formatted usage'),
            'live' => new \core_external\external_value(PARAM_INT, 'Open attempts'),
            'livelabel' => new \core_external\external_value(PARAM_TEXT, 'Formatted open attempts'),
            'hasstats' => new \core_external\external_value(PARAM_BOOL, 'Item statistics available'),
            'attempts' => new \core_external\external_value(PARAM_INT, 'Attempts behind the statistics'),
            'facility' => new \core_external\external_value(PARAM_TEXT, 'Formatted facility'),
            'discrimination' => new \core_external\external_value(PARAM_TEXT, 'Formatted discrimination index'),
            'options' => new \core_external\external_multiple_structure(new \core_external\external_single_structure([
                'label' => new \core_external\external_value(PARAM_RAW, 'Answer, plain text'),
                'haspct' => new \core_external\external_value(PARAM_BOOL, 'Selection rate known for this answer'),
                'pct' => new \core_external\external_value(PARAM_FLOAT, 'Selection rate in percent'),
                'width' => new \core_external\external_value(PARAM_INT, 'Bar width in percent'),
                'correct' => new \core_external\external_value(PARAM_BOOL, 'Gives credit'),
                'dead' => new \core_external\external_value(PARAM_BOOL, 'Distractor nobody chose'),
            ])),
            'hasoptions' => new \core_external\external_value(PARAM_BOOL, 'Selection rates available'),
        ]);
    }
}
