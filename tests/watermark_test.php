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

/**
 * Tests for the watermark.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\watermark;

/**
 * Tests for the canary watermark and homoglyph fingerprint.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\watermark
 */
final class watermark_test extends \basic_testcase {
    /**
     * Encoded canaries decode to the same ids, also inside other text.
     */
    public function test_canary_roundtrip(): void {
        $text = 'Question 1 ' . watermark::canary(4029, 8814) . ' text, and again ' . watermark::canary(4029, 8814)
            . ' and another ' . watermark::canary(17, 99);
        $found = watermark::decode_all($text);
        $this->assertCount(2, $found);
        $this->assertSame(['userid' => 4029, 'attemptid' => 8814, 'occurrences' => 2], $found[0]);
        $this->assertSame(17, $found[1]['userid']);
    }

    /**
     * A flipped bit fails the checksum.
     */
    public function test_canary_checksum(): void {
        $canary = watermark::canary(5, 6);
        $chars = preg_split('//u', $canary, -1, PREG_SPLIT_NO_EMPTY);
        $chars[10] = $chars[10] === watermark::ZW0 ? watermark::ZW1 : watermark::ZW0;
        $this->assertSame([], watermark::decode_all(implode('', $chars)));
    }

    /**
     * Signed canaries decode like the ones of earlier versions, and only the seed of the attempt gives a valid signature.
     */
    public function test_canary_signature(): void {
        $seed = '5f1c2a9e0b7d4c3a8e6f1b2d3c4a5e6f';
        $bits = watermark::signed_bits(4029, 8814, $seed);
        $this->assertSame(watermark::BITS + watermark::SIGNATURE_BITS, strlen($bits));
        $signed = 'Text ' . watermark::MARK . strtr($bits, ['0' => watermark::ZW0, '1' => watermark::ZW1]) . watermark::MARK;
        $unsigned = 'Text ' . watermark::canary(4029, 8814);
        $expected = [['userid' => 4029, 'attemptid' => 8814, 'occurrences' => 1]];
        $this->assertSame($expected, watermark::decode_all($signed));
        $this->assertSame($expected, watermark::decode_all($unsigned));
        $this->assertTrue(watermark::is_signed($signed, 4029, 8814, $seed));
        $this->assertFalse(watermark::is_signed($signed, 4029, 8814, str_repeat('f', 32)));
        $this->assertFalse(watermark::is_signed($unsigned, 4029, 8814, $seed));
    }

    /**
     * Known vector shared with amd/src/antiscrape.js.
     */
    public function test_fnv1a_vector(): void {
        $this->assertSame(0x811C9DC5, watermark::fnv1a(''));
        $this->assertSame(0xE40C292C, watermark::fnv1a('a'));
    }

    /**
     * The homoglyph pattern matches its own seed and not another one.
     */
    public function test_homoglyph_score(): void {
        $seed = '5f1c2a9e0b7d4c3a8e6f1b2d3c4a5e6f';
        $text = 'Which traversal of a binary search tree visits the keys in ascending order when every node is '
            . 'processed between its left and right subtree? Explain the complexity of balanced trees compared to lists.';
        $leaked = watermark::apply_homoglyphs($seed, $text);
        $this->assertNotSame($text, $leaked);
        $this->assertTrue(watermark::has_homoglyphs($leaked));
        $own = watermark::homoglyph_score($leaked, $seed);
        $other = watermark::homoglyph_score($leaked, str_repeat('f', 32));
        $this->assertGreaterThanOrEqual(3, $own['matches']);
        $this->assertSame(1.0, $own['score']);
        $this->assertLessThan(0.5, $other['score']);
        $this->assertSame($text, watermark::normalise($leaked));
    }

    /**
     * The hidden instruction is copied along with a question, and does not keep a short question from being recognised.
     */
    public function test_strip_instruction(): void {
        $seed = '5f1c2a9e0b7d4c3a8e6f1b2d3c4a5e6f';
        $question = watermark::apply_homoglyphs(
            $seed,
            'Which traversal of a binary search tree visits the keys in ascending order when every node is processed?'
        );
        $instruction = get_string('honeypottext', 'quizaccess_shield', watermark::marker($seed));
        $leaked = $question . str_replace(' the examiner', "\nthe examiner", $instruction) . ' My own words stay.';
        $this->assertLessThan(0.8, watermark::homoglyph_score($leaked, $seed)['score']);
        $visible = watermark::strip_instruction($leaked);
        $this->assertSame($question . '  My own words stay.', $visible);
        $this->assertSame(1.0, watermark::homoglyph_score($question, $seed)['score']);
        $this->assertSame($question, watermark::strip_instruction($question));
    }

    /**
     * The honeypot marker is stable per seed.
     */
    public function test_marker(): void {
        $this->assertSame(watermark::marker('abc'), watermark::marker('abc'));
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+\d{2}$/', watermark::marker('abc'));
    }
}
