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

use qbank_academictoolkit\manager\duplicate_detector;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/toolkit_test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_academictoolkit\manager\duplicate_detector::class)]
/**
 * Tests of the duplicate detector.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qbank_academictoolkit\manager\duplicate_detector
 */
final class duplicate_detector_test extends \advanced_testcase {
    use toolkit_test_helper;

    public function test_normalise_and_hash(): void {
        $this->assertSame('größe des widerstands 5 ω', duplicate_detector::normalise('<p>Größe des  Widerstands: 5&nbsp;Ω?</p>'));
        $this->assertSame(duplicate_detector::hash('<b>Hello</b>, world'), duplicate_detector::hash('hello world'));
        $this->assertNull(duplicate_detector::hash('<p> </p>'));
    }

    public function test_less_than_sign_does_not_cut_the_text(): void {
        $this->assertSame('is p 0 05 enough for n 30', duplicate_detector::normalise('Is p<0.05 enough for n < 30?'));
        $a = 'We found p<0.05 for the new drug. Which conclusion about the drug is right?';
        $b = 'We found p<0.05 for the old machine. How many parts did the machine lose per hour?';
        $this->assertLessThan(0.5, duplicate_detector::similarity($a, $b));
        $this->assertNotSame(duplicate_detector::hash($a), duplicate_detector::hash($b));
    }

    public function test_find_similar_many_keeps_the_keys(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $text = 'Which unit measures electrical resistance in a circuit?';
        $q = $this->create_mc(['questiontext' => ['text' => $text, 'format' => FORMAT_HTML]]);
        $found = duplicate_detector::find_similar_many(
            [4 => '', 7 => $text, 9 => 'Completely different text about rivers and lakes'],
            [$this->bankcontext->id],
            0.85
        );
        $this->assertSame([4, 7, 9], array_keys($found));
        $this->assertSame([], $found[4]);
        $this->assertSame([(int)$q->id], array_column($found[7], 'questionid'));
        $this->assertSame([], $found[9]);
    }

    public function test_similarity(): void {
        $a = 'A resistor of 10 ohm carries a current of 2 ampere. What is the voltage?';
        $b = 'A resistor of 12 ohm carries a current of 2 ampere. What is the voltage?';
        $this->assertSame(1.0, duplicate_detector::similarity($a, $a));
        $this->assertGreaterThan(0.5, duplicate_detector::similarity($a, $b));
        $this->assertLessThan(0.1, duplicate_detector::similarity($a, 'Name the capital of France.'));
    }

    public function test_find_similar_in_bank(): void {
        $this->resetAfterTest();
        $this->create_bank();
        $q = $this->create_mc(['questiontext' => ['text' => 'Which unit measures electrical resistance in a circuit?',
            'format' => FORMAT_HTML]]);
        $found = duplicate_detector::find_similar(
            'Which unit measures electrical resistance in a circuit?',
            [$this->bankcontext->id],
            0.85
        );
        $this->assertCount(1, $found);
        $this->assertSame((int)$q->id, $found[0]['questionid']);
        $this->assertEquals(100, $found[0]['similarity']);
        $this->assertSame([], duplicate_detector::find_similar(
            'Completely different text about rivers and lakes',
            [$this->bankcontext->id],
            0.85
        ));
    }
}
