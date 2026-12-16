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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qbank_academictoolkit\manager\duplicate_detector;
use qbank_academictoolkit\manager\psychometric_sync;

/**
 * Inline X-Ray data of a question: prompt, answers, marks, feedback and selection rates.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_xray extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionid' => new external_value(PARAM_INT, 'Question id'),
        ]);
    }

    /**
     * Format a question text area with preview file URLs.
     *
     * @param string $text
     * @param int $format
     * @param \stdClass $data
     * @param \context $context
     * @param string $area file area
     * @param int $itemid
     * @return string
     */
    protected static function format(
        string $text,
        int $format,
        \stdClass $data,
        \context $context,
        string $area,
        int $itemid
    ): string {
        $text = question_rewrite_question_preview_urls(
            $text,
            (int)$data->id,
            $context->id,
            'question',
            $area,
            $itemid,
            $context->id,
            'core_question'
        );
        return format_text($text, $format, ['context' => $context, 'noclean' => false, 'para' => false]);
    }

    /**
     * Build the X-Ray.
     *
     * @param int $questionid
     * @return array
     */
    public static function execute(int $questionid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['questionid' => $questionid]);
        [$data, $context] = question_helper::load($params['questionid']);
        self::validate_context($context);
        question_helper::require_view($data, $context);

        $stats = psychometric_sync::get_many([(int)$data->questionbankentryid])[(int)$data->questionbankentryid] ?? null;
        $distractors = $stats && $stats->distractorjson ? (array)json_decode($stats->distractorjson, true) : [];

        $answers = [];
        foreach ($data->options->answers ?? [] as $answer) {
            $fraction = (float)$answer->fraction;
            $key = duplicate_detector::normalise(html_to_text((string)$answer->answer, 0, false));
            $pct = $distractors[$key]['pct'] ?? null;
            $answers[] = [
                'text' => self::format(
                    (string)$answer->answer,
                    (int)($answer->answerformat ?? FORMAT_PLAIN),
                    $data,
                    $context,
                    'answer',
                    (int)$answer->id
                ),
                'fraction' => format_float($fraction * 100, 0) . ' %',
                'correct' => $fraction > 0,
                'feedback' => self::format(
                    (string)($answer->feedback ?? ''),
                    (int)($answer->feedbackformat ?? FORMAT_HTML),
                    $data,
                    $context,
                    'answerfeedback',
                    (int)$answer->id
                ),
                'haspct' => $distractors && $pct !== null,
                'pct' => $pct === null ? 0.0 : (float)$pct,
                'dead' => $distractors && $fraction <= 0 && (float)($pct ?? 0) == 0.0,
            ];
        }
        $qtype = \question_bank::get_qtype($data->qtype, false);
        return [
            'questionid' => (int)$data->id,
            'qtypename' => $qtype->local_name(),
            'defaultmark' => format_float((float)$data->defaultmark, 2, true, true),
            'questiontext' => self::format(
                (string)$data->questiontext,
                (int)$data->questiontextformat,
                $data,
                $context,
                'questiontext',
                (int)$data->id
            ),
            'generalfeedback' => self::format(
                (string)$data->generalfeedback,
                (int)$data->generalfeedbackformat,
                $data,
                $context,
                'generalfeedback',
                (int)$data->id
            ),
            'answers' => $answers,
            'hasanswers' => !empty($answers),
            'hasstats' => (bool)$distractors,
            'attempts' => $stats ? (int)$stats->attemptcount : 0,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'questionid' => new external_value(PARAM_INT, 'Question id'),
            'qtypename' => new external_value(PARAM_TEXT, 'Question type name'),
            'defaultmark' => new external_value(PARAM_RAW, 'Default mark'),
            'questiontext' => new external_value(PARAM_RAW, 'Formatted question text'),
            'generalfeedback' => new external_value(PARAM_RAW, 'Formatted general feedback'),
            'answers' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Formatted answer'),
                'fraction' => new external_value(PARAM_TEXT, 'Grade in percent'),
                'correct' => new external_value(PARAM_BOOL, 'Gives credit'),
                'feedback' => new external_value(PARAM_RAW, 'Formatted feedback'),
                'haspct' => new external_value(PARAM_BOOL, 'Selection rate known'),
                'pct' => new external_value(PARAM_FLOAT, 'Selection rate in percent'),
                'dead' => new external_value(PARAM_BOOL, 'Distractor nobody chose'),
            ])),
            'hasanswers' => new external_value(PARAM_BOOL, 'Answers available'),
            'hasstats' => new external_value(PARAM_BOOL, 'Selection statistics available'),
            'attempts' => new external_value(PARAM_INT, 'Attempts behind the statistics'),
        ]);
    }
}
