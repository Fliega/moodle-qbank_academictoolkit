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

use qbank_academictoolkit\manager\psychometric_sync;

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\psychometric_sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\local\page_helper::class)]
/**
 * Classes that need the question library load it themselves.
 *
 * Cron runs a task in a process in which nothing else may have loaded the library. A normal unit test cannot show this,
 * because the start of PHPUnit loads the libraries of all activities, and the quiz brings the question library along.
 * The files are therefore loaded by a bare PHP process, with an empty file in place of the library.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\psychometric_sync
 * @covers     \qbank_academictoolkit\local\page_helper
 */
final class library_loading_test extends \advanced_testcase {
    /**
     * Loading the class loads the question library.
     *
     * @dataProvider classes_provider
     * @param string $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('classes_provider')]
    public function test_question_library_is_loaded(string $class): void {
        $dir = make_request_directory();
        file_put_contents($dir . '/questionlib.php', '<?php echo "question library loaded";');
        $code = 'define("MOODLE_INTERNAL", true); $CFG = (object)["libdir" => $argv[1], "dirroot" => $argv[1]]; require($argv[2]);';
        $file = (new \ReflectionClass($class))->getFileName();
        $command = implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-r', $code, '--', $dir, $file]));
        exec($command . ' 2>&1', $output, $status);
        $this->assertSame([0, 'question library loaded'], [$status, implode("\n", $output)]);
    }

    /**
     * Classes that use functions or classes of the question library.
     *
     * @return array
     */
    public static function classes_provider(): array {
        return [
            'statistics' => [psychometric_sync::class],
            'pages' => [page_helper::class],
        ];
    }
}
