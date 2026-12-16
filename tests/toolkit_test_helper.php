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

/**
 * Shared setup for the toolkit tests: a course with a question bank and questions.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait toolkit_test_helper {
    /** @var \stdClass */
    protected $course;
    /** @var \stdClass */
    protected $qbank;
    /** @var \context_module */
    protected $bankcontext;
    /** @var \stdClass */
    protected $category;

    /**
     * Create a course with a shared question bank and one category.
     */
    protected function create_bank(): void {
        $this->course = $this->getDataGenerator()->create_course();
        $this->qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id]);
        $this->bankcontext = \context_module::instance($this->qbank->cmid);
        $this->category = $this->question_generator()->create_question_category(['contextid' => $this->bankcontext->id]);
    }

    /**
     * Core question generator.
     *
     * @return \core_question_generator
     */
    protected function question_generator(): \core_question_generator {
        return $this->getDataGenerator()->get_plugin_generator('core_question');
    }

    /**
     * Toolkit generator.
     *
     * @return \qbank_academictoolkit_generator
     */
    protected function toolkit_generator(): \qbank_academictoolkit_generator {
        return $this->getDataGenerator()->get_plugin_generator('qbank_academictoolkit');
    }

    /**
     * Create a multiple choice question in the bank category.
     *
     * @param array $overrides
     * @return \stdClass
     */
    protected function create_mc(array $overrides = []): \stdClass {
        return $this->question_generator()->create_question(
            'multichoice',
            'one_of_four',
            ['category' => $this->category->id] + $overrides
        );
    }

    /**
     * Bank entry id of a question.
     *
     * @param int $questionid
     * @return int
     */
    protected function entry_of(int $questionid): int {
        global $DB;
        return (int)$DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $questionid]);
    }
}
