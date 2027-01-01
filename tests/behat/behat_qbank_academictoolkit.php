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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Steps of the Academic Toolkit.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qbank_academictoolkit extends behat_base {
    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside the academic toolkit
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Stops the page change after the next sending of the form, as the Escape key does.
     *
     * @Given sending the blueprint is stopped beside the academic toolkit
     */
    public function sending_is_stopped(): void {
        $this->execute_script("const stop = (e) => {
                if (!e.defaultPrevented) {
                    e.preventDefault();
                    window.removeEventListener('submit', stop);
                }
            };
            window.addEventListener('submit', stop);");
    }

    /**
     * Lets every further request of the page fail.
     *
     * @Given the connection is lost beside the academic toolkit
     */
    public function the_connection_is_lost(): void {
        $this->execute_script("window.fetch = () => Promise.reject(new TypeError('Failed to fetch'));");
    }

    /**
     * Pages of the toolkit.
     *
     * | overview, coverage, assembler, import, settings | name of the question bank | the page of the bank            |
     * | variants                                         | name of a question        | Variant Studio of the question  |
     * | policy                                           | name of a policy          | form of the policy              |
     * | readiness                                        | idnumber of a category    | readiness of the category       |
     *
     * @param string $type Page.
     * @param string $identifier Name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        $type = strtolower($type);
        $folder = '/question/bank/academictoolkit/';
        if ($type === 'policy') {
            $id = $DB->get_field('qbank_academictoolkit_policy', 'id', ['name' => $identifier], MUST_EXIST);
            return new moodle_url($folder . 'policies.php', ['action' => 'edit', 'id' => $id]);
        }
        if ($type === 'readiness') {
            $id = $DB->get_field('course_categories', 'id', ['idnumber' => $identifier], MUST_EXIST);
            return new moodle_url($folder . 'rollup.php', ['categoryid' => $id]);
        }
        if ($type === 'variants') {
            $question = $DB->get_record_sql("SELECT q.id, ctx.instanceid
                                               FROM {question} q
                                               JOIN {question_versions} qv ON qv.questionid = q.id
                                               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                                               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                                               JOIN {context} ctx ON ctx.id = qc.contextid
                                              WHERE q.name = ?", [$identifier], MUST_EXIST);
            return new moodle_url($folder . 'variants.php', ['cmid' => $question->instanceid, 'id' => $question->id]);
        }
        if (in_array($type, ['overview', 'coverage', 'assembler', 'import', 'settings'], true)) {
            $cm = get_coursemodule_from_instance(
                'qbank',
                $DB->get_field('qbank', 'id', ['name' => $identifier], MUST_EXIST),
                strictness: MUST_EXIST
            );
            return new moodle_url($folder . 'toolkit.php', ['cmid' => $cm->id, 'view' => $type]);
        }
        throw new Exception("Unknown page: $type");
    }

    /**
     * Logs in from another tab, while the page stays as it is. In Behat, the password is the user name.
     *
     * @When :username logs in again in another tab beside the academic toolkit
     * @param string $username User name.
     */
    public function logs_in_beside(string $username): void {
        $name = json_encode(rawurlencode($username));
        $this->execute_script(<<<JS
            const request = new XMLHttpRequest();
            const address = M.cfg.wwwroot + '/login/index.php';
            request.open('GET', address, false);
            request.send();
            const token = /name="logintoken" value="(\\w+)"/.exec(request.responseText)[1];
            request.open('POST', address, false);
            request.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            request.send('logintoken=' + token + '&username=' + {$name} + '&password=' + {$name});
            JS);
    }

    /**
     * Checks that the person who is logged in gets no page. Any error page would fail the step, so it is left again here.
     *
     * @Then the academic toolkit refuses the :page page of :name
     * @param string $page Page, see resolve_page_instance_url().
     * @param string $name Name.
     */
    public function page_is_refused(string $page, string $name): void {
        $this->getSession()->visit($this->locate_path($this->resolve_page_instance_url($page, $name)->out_as_local_url(false)));
        $html = $this->getSession()->getPage();
        $text = ($html->find('css', '#region-main, #page-content, .box.errorbox') ?? $html)->getText();
        $this->getSession()->visit($this->locate_path('/'));
        $refusals = "/do not currently have permissions|You don't have permission to view|Access denied|"
            . "You don't have access to this activity|this activity is currently hidden/i";
        if (!preg_match($refusals, $text)) {
            throw new \Behat\Mink\Exception\ExpectationException(
                'The page was not refused: ' . core_text::substr($text, 0, 500),
                $this->getSession()
            );
        }
    }
}
