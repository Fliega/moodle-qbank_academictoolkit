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

namespace qbank_academictoolkit\output;

use core\output\datafilter;
use core_question\local\bank\question_version_status;
use core_question\local\bank\view;
use qbank_academictoolkit\local\page_helper;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Bank purpose strip shown above the question list: purpose switcher, KPI pills and toggles.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purpose_strip implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \context $context bank context
     * @param \stdClass $profile resolved profile
     * @param view|null $qbank question bank view, used to build filter links
     */
    public function __construct(
        /** @var \context bank context */
        protected \context $context,
        /** @var \stdClass resolved profile */
        protected \stdClass $profile,
        /** @var view|null question bank view, used to build filter links */
        protected ?view $qbank = null,
    ) {
    }

    /**
     * Link to the bank list with one toolkit filter added to the current filters.
     *
     * @param string $key condition key
     * @param array $values filter values
     * @return string|null
     */
    protected function filter_url(string $key, array $values): ?string {
        if (!$this->qbank) {
            return null;
        }
        $filters = (array)$this->qbank->get_pagevars('filter');
        // The figures count the whole bank, so the list has to show all categories too.
        $filters['category'] = page_helper::whole_bank_filter((int)$this->context->id);
        $filters[$key] = ['name' => $key, 'jointype' => datafilter::JOINTYPE_ANY, 'values' => $values, 'filteroptions' => []];
        return (new \moodle_url($this->qbank->base_url(), ['filter' => json_encode($filters)]))->out(false);
    }

    /**
     * Counts for the KPI pills, one query.
     *
     * @return \stdClass
     */
    protected function kpis(): \stdClass {
        global $DB, $USER;
        $t = $this->profile->thresholds;
        $sql = "SELECT SUM(CASE WHEN p.attemptcount > 0 AND (p.discriminationindex < :mindisc
                                OR p.facilityindex < :flow OR p.facilityindex > :fhigh) THEN 1 ELSE 0 END) AS triage,
                       SUM(CASE WHEN qv.status = :draft AND m.revieweruserid = :me THEN 1 ELSE 0 END) AS myreview,
                       SUM(CASE WHEN m.lintstatus = :linterror THEN 1 ELSE 0 END) AS linterrors
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid AND q.parent = 0
             LEFT JOIN {qbank_academictoolkit_entry_meta} m ON m.questionbankentryid = qbe.id
             LEFT JOIN {qbank_academictoolkit_psychometrics} p ON p.questionbankentryid = qbe.id
                 WHERE qc.contextid = :contextid AND qv.status <> :hidden
                   AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v WHERE v.questionbankentryid = qbe.id)";
        $row = $DB->get_record_sql($sql, [
            'mindisc' => $t['min_discrimination'], 'flow' => $t['facility_low'], 'fhigh' => $t['facility_high'],
            'draft' => question_version_status::QUESTION_STATUS_DRAFT, 'me' => $USER->id,
            'linterror' => toolkit::LINT_ERROR, 'contextid' => $this->context->id, 'hidden' => 'hidden',
        ]);
        return (object)[
            'triage' => (int)($row->triage ?? 0),
            'myreview' => (int)($row->myreview ?? 0),
            'linterrors' => (int)($row->linterrors ?? 0),
        ];
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        global $PAGE;
        $canconfigure = has_capability('qbank/academictoolkit:configurebank', $this->context) && !$this->profile->locked;
        $purposes = [];
        $featuremap = [];
        foreach (profile_manager::PURPOSES as $purpose) {
            $purposes[] = [
                'key' => $purpose,
                'label' => get_string('purpose_' . $purpose, toolkit::COMPONENT),
                'help' => get_string('purpose_' . $purpose . '_desc', toolkit::COMPONENT),
                'active' => $purpose === $this->profile->purpose,
                'disabled' => !$canconfigure,
            ];
            $featuremap[$purpose] = profile_manager::features_for($purpose);
        }
        $kpis = $this->kpis();
        $cmid = (int)$this->context->instanceid;

        $PAGE->requires->js_call_amd('qbank_academictoolkit/purpose_strip', 'init');
        $PAGE->requires->js_call_amd('qbank_academictoolkit/inspector_drawer', 'init');
        $PAGE->requires->js_call_amd('qbank_academictoolkit/xray', 'init');

        return [
            'contextid' => (int)$this->context->id,
            'cmid' => $cmid,
            'purposes' => $purposes,
            'featuremap' => json_encode($featuremap),
            'allfeatures' => json_encode(profile_manager::all_features()),
            'locked' => $this->profile->locked,
            'policyname' => $this->profile->policyname,
            'canconfigure' => $canconfigure,
            'triage' => $kpis->triage,
            'hastriage' => $kpis->triage > 0,
            'myreview' => $kpis->myreview,
            'linterrors' => $kpis->linterrors,
            'expandall' => (bool)get_user_preferences('qbank_academictoolkit_expandall', false),
            'psychoactive' => in_array('psychometrics', $this->profile->features, true),
            'toolkiturl' => (new \moodle_url('/question/bank/academictoolkit/toolkit.php', ['cmid' => $cmid]))->out(false),
            'triageurl' => $this->filter_url('qbatexposure', ['triage']),
            'reviewurl' => $this->filter_url('qbatreview', ['mine']),
            'linterrorurl' => $this->filter_url('qbatlint', [toolkit::LINT_ERROR]),
            'canapprove' => has_capability('qbank/academictoolkit:approveitems', $this->context),
        ];
    }
}
