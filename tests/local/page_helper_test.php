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

namespace qbank_academictoolkit\local;

use qbank_academictoolkit\toolkit_test_helper;
use qbank_managecategories\category_condition;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\local\page_helper::class)]
/**
 * Tests of the page helper.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\local\page_helper
 */
final class page_helper_test extends \advanced_testcase {
    use toolkit_test_helper;

    /**
     * The links behind the bank figures list questions of every category, not only of the default one.
     */
    public function test_filtered_bank_url_covers_all_categories(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
        question_get_default_category($this->bankcontext->id, true);
        $child = $this->question_generator()->create_question_category([
            'contextid' => $this->bankcontext->id,
            'parent' => $this->category->id,
        ]);

        $url = page_helper::filtered_bank_url((int)$this->qbank->cmid, $this->bankcontext->id, ['qbatlint' => [3]]);
        $filter = json_decode($url->get_param('filter'), true);
        $this->assertSame([3], $filter['qbatlint']['values']);

        [$where, $params] = category_condition::build_query_from_filter($filter['category']);
        $found = $DB->get_fieldset_sql(
            'SELECT qbe.questioncategoryid FROM (SELECT id AS questioncategoryid FROM {question_categories}) qbe WHERE ' . $where,
            $params
        );
        $this->assertContainsEquals($this->category->id, $found);
        $this->assertContainsEquals($child->id, $found);
    }
}
