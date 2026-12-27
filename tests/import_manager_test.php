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

use qbank_academictoolkit\manager\import_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\import_manager::class)]
/**
 * Tests of the import with a preview.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\import_manager
 */
final class import_manager_test extends \advanced_testcase {
    use toolkit_test_helper;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_bank();
    }

    /**
     * People who may add questions but not see those of others are told of a similar question, not of its name.
     */
    public function test_similar_question_of_others(): void {
        $this->create_mc(['name' => 'Secret name', 'questiontext' => ['text' => 'Why is the sky blue?', 'format' => FORMAT_HTML]]);
        $path = make_request_directory() . '/import';
        file_put_contents($path, '::New:: Why is the sky blue? {T}');
        $preview = fn() => import_manager::preview($path, 'gift', $this->bankcontext)[0]['duplicates'][0];
        $this->assertSame('Secret name', $preview()['name']);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        $this->assertSame(get_string('duplicatehidden', 'qbank_academictoolkit'), $preview()['name']);
        $this->assertEquals(100, $preview()['similarity']);
    }

    /**
     * Files of both formats, each with the two questions "Salt & water" and "Second".
     *
     * @return array
     */
    public static function file_provider(): array {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz>';
        foreach (['Salt &amp; water', 'Second'] as $name) {
            $xml .= '<question type="truefalse"><name><text>' . $name . '</text></name><questiontext format="html"><text>Text of '
                . $name . '</text></questiontext><answer fraction="100"><text>true</text></answer>'
                . '<answer fraction="0"><text>false</text></answer></question>';
        }
        return [
            'GIFT' => ['gift', "::Salt & water:: Text of the first {T}\n\n::Second:: Text of the second {F}\n"],
            'GIFT with a byte order mark' => [
                'gift',
                "\u{FEFF}::Salt & water:: The first {T}\r\n\r\n::Second:: The second {F}\r\n",
            ],
            'Moodle XML' => ['xml', $xml . '</quiz>'],
        ];
    }

    /**
     * The preview reads what the import then saves.
     *
     * @dataProvider file_provider
     * @param string $format
     * @param string $content
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('file_provider')]
    public function test_preview_and_import(string $format, string $content): void {
        global $DB;
        $path = make_request_directory() . '/questions';
        file_put_contents($path, $content);

        $items = import_manager::preview($path, $format, $this->bankcontext);
        $this->assertSame(['Salt & water', 'Second'], array_column($items, 'name'));
        $this->assertSame(['truefalse', 'truefalse'], array_column($items, 'qtype'));

        $ids = import_manager::import($path, $format, $this->category, $this->bankcontext);
        $this->assertCount(2, $ids);
        $this->assertSame('Salt & water', $DB->get_field('question', 'name', ['id' => $ids[0]]));
    }

    public function test_preview_of_a_file_without_questions(): void {
        $path = make_request_directory() . '/questions';
        file_put_contents($path, '');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorimportempty', 'qbank_academictoolkit'));
        import_manager::preview($path, 'gift', $this->bankcontext);
    }
}
