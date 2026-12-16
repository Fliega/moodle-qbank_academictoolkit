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

namespace qbank_academictoolkit;

use core\context;
use core_question\local\bank\navigation_node_base;
use core_question\local\bank\plugin_features_base;
use core_question\local\bank\view;
use qbank_academictoolkit\manager\profile_manager;

/**
 * Entry point of the plugin into the question bank view.
 *
 * Every column, action and filter is registered here; which of them show depends on
 * the bank purpose. Columns of inactive features are still rendered hidden, so a purpose
 * change can reveal them without a page reload.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugin_feature extends plugin_features_base {
    /**
     * Whether the current user may see the toolkit in this bank.
     *
     * @param view|null $qbank
     * @return bool
     */
    protected static function can_view(?view $qbank): bool {
        if (!$qbank) {
            return false;
        }
        $context = $qbank->get_most_specific_context();
        return $context instanceof \context_module && has_capability('qbank/academictoolkit:view', $context);
    }

    #[\Override]
    public function get_question_columns($qbank): array {
        if (!self::can_view($qbank)) {
            return [];
        }
        return [
            new columns\expander_column($qbank),
            new columns\linter_status_column($qbank),
            new columns\usage_radar_column($qbank),
            new columns\psychometric_column($qbank),
            new columns\outcome_badge_column($qbank),
        ];
    }

    #[\Override]
    public function get_question_actions(view $qbank): array {
        if (!self::can_view($qbank)) {
            return [];
        }
        return [
            new actions\inspect_action($qbank),
            new actions\clone_variants_action($qbank),
        ];
    }

    #[\Override]
    public function get_bulk_actions(view $qbank): array {
        if (!self::can_view($qbank)) {
            return [];
        }
        return [
            new actions\bulk_outcome_tag_action($qbank),
            new actions\bulk_review_action($qbank),
            new actions\bulk_retire_action($qbank),
        ];
    }

    #[\Override]
    public function get_question_filters(?view $qbank = null): array {
        return [
            new filters\linter_condition($qbank),
            new filters\outcome_condition($qbank),
            new filters\bloom_condition($qbank),
            new filters\exposure_condition($qbank),
            new filters\review_queue_condition($qbank),
        ];
    }

    #[\Override]
    public function get_navigation_node(): ?navigation_node_base {
        return new navigation\toolkit_navigation_node();
    }

    #[\Override]
    public function get_question_bank_controls(view $qbank, context $context, int $categoryid): array {
        if (!self::can_view($qbank)) {
            return [];
        }
        $bankcontext = $qbank->get_most_specific_context();
        return [
            50 => new output\purpose_strip($bankcontext, profile_manager::get_profile($bankcontext), $qbank),
        ];
    }
}
