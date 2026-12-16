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

namespace qbank_academictoolkit\columns;

use qbank_academictoolkit\local\toolkit;

/**
 * Pre-flight lint badge; opens the inspector drawer with the findings and quick fixes.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class linter_status_column extends toolkit_column_base {
    #[\Override]
    protected function get_feature(): string {
        return 'linter';
    }

    #[\Override]
    public function get_name() {
        return 'qbatlinter';
    }

    #[\Override]
    public function get_title() {
        return get_string('collinter', 'qbank_academictoolkit');
    }

    #[\Override]
    public function is_sortable() {
        return 'qbatm.lintstatus';
    }

    #[\Override]
    protected function display_content($question, $rowclasses): void {
        echo $this->render('lint_badge', self::badge_context(
            (int)$question->id,
            (int)($question->qbatlintstatus ?? 0),
            $question->qbatlintissues ?? null
        ));
    }

    /**
     * Template context of a lint badge.
     *
     * @param int $questionid
     * @param int $status
     * @param string|null $issuesjson
     * @return array
     */
    public static function badge_context(int $questionid, int $status, ?string $issuesjson): array {
        $issues = $issuesjson ? (array)json_decode($issuesjson, true) : [];
        $errors = count(array_filter($issues, fn($i) => ($i['severity'] ?? '') === 'error'));
        $warnings = count($issues) - $errors;
        switch ($status) {
            case toolkit::LINT_PASS:
                $label = get_string('lintpass', 'qbank_academictoolkit');
                $style = 'success';
                break;
            case toolkit::LINT_WARNING:
                $label = get_string($warnings === 1 ? 'lintwarning1' : 'lintwarnings', 'qbank_academictoolkit', $warnings);
                $style = 'warning';
                break;
            case toolkit::LINT_ERROR:
                $label = get_string($errors === 1 ? 'linterror1' : 'linterrors', 'qbank_academictoolkit', $errors);
                $style = 'danger';
                break;
            default:
                $label = get_string('lintunchecked', 'qbank_academictoolkit');
                $style = 'secondary';
        }
        return [
            'questionid' => $questionid,
            'label' => $label,
            'style' => $style,
            'status' => $status,
        ];
    }
}
