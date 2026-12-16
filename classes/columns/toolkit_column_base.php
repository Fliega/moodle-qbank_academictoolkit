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

use core_question\local\bank\column_base;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Shared behaviour of the toolkit columns: feature visibility, joins and profile access.
 *
 * Metadata and statistics are one-to-one with the bank entry, so they come in through
 * LEFT JOINs on the main question query: no extra query per row or per page.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class toolkit_column_base extends column_base {
    /** @var \stdClass|null Resolved bank profile. */
    protected ?\stdClass $profile = null;

    /**
     * Feature that controls the visibility of this column.
     *
     * @return string
     */
    abstract protected function get_feature(): string;

    /**
     * Profile of the bank being displayed.
     *
     * @return \stdClass
     */
    protected function profile(): \stdClass {
        if ($this->profile === null) {
            $this->profile = profile_manager::get_profile($this->qbank->get_most_specific_context());
        }
        return $this->profile;
    }

    #[\Override]
    public function get_extra_classes(): array {
        $feature = $this->get_feature();
        $classes = ['qbat-col', 'qbat-feature-' . $feature];
        if (!in_array($feature, $this->profile()->features, true)) {
            $classes[] = 'd-none';
        }
        return $classes;
    }

    #[\Override]
    public function get_extra_joins(): array {
        return [
            'qbatm' => 'LEFT JOIN {qbank_academictoolkit_entry_meta} qbatm ON qbatm.questionbankentryid = qbe.id',
            'qbatp' => 'LEFT JOIN {qbank_academictoolkit_psychometrics} qbatp ON qbatp.questionbankentryid = qbe.id',
        ];
    }

    #[\Override]
    public function get_required_fields(): array {
        return [
            'qbatm.lintstatus AS qbatlintstatus',
            'qbatm.lintissuesjson AS qbatlintissues',
            'qbatm.outcomecode AS qbatoutcome',
            'qbatm.bloomlevel AS qbatbloom',
            'qbatm.lastexposedtime AS qbatlastexposed',
            'qbatm.exposurecount AS qbatexposures',
            'qbatm.variantparentid AS qbatvariantparent',
            'qbatp.attemptcount AS qbatattempts',
            'qbatp.facilityindex AS qbatfacility',
            'qbatp.discriminationindex AS qbatdisc',
        ];
    }

    #[\Override]
    public function get_default_width(): int {
        return 120;
    }

    /**
     * Render a template of this plugin.
     *
     * @param string $template name without component
     * @param array $context
     * @return string
     */
    protected function render(string $template, array $context): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('qbank_academictoolkit/' . $template, $context);
    }
}
