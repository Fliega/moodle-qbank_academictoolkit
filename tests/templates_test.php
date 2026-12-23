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

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\output\renderer::class)]
/**
 * Renders every template with its documented example context.
 *
 * Catches unknown language strings ({{#str}} with a wrong key or component) and broken markup
 * helpers before they reach a page.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\output\renderer
 */
final class templates_test extends \advanced_testcase {
    /**
     * Each template renders its example without debugging output.
     */
    public function test_examples_render(): void {
        global $CFG, $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $PAGE->set_context(\context_system::instance());
        $files = glob($CFG->dirroot . '/question/bank/academictoolkit/templates/*.mustache');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertMatchesRegularExpression('/Example context \(json\):\s*(\{.*\})\s*\}\}/s', $source, basename($file));
            preg_match('/Example context \(json\):\s*(\{.*?\})\s*\}\}/s', $source, $matches);
            $context = json_decode($matches[1], true);
            $this->assertIsArray($context, basename($file) . ' example is not valid JSON');
            $html = $OUTPUT->render_from_template('qbank_academictoolkit/' . basename($file, '.mustache'), $context);
            $this->assertIsString($html);
            $this->assertDebuggingNotCalled(basename($file));
        }
    }
}
