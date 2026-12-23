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
 * Tests for scoring and correlation.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\risk_scorer;

/**
 * Tests for risk_scorer::compute().
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\risk_scorer
 */
final class risk_scorer_test extends \advanced_testcase {
    /** @var int */
    private $id = 0;

    /**
     * Event record.
     *
     * @param string $type
     * @param int $ms
     * @param int $slot
     * @param array $evidence
     * @return \stdClass
     */
    private function e(string $type, int $ms, int $slot = 0, array $evidence = []): \stdClass {
        return (object)['id' => ++$this->id, 'eventtype' => $type, 'clientms' => $ms, 'slot' => $slot,
            'evidence' => json_encode($evidence)];
    }

    /**
     * Copy, tab away, return, paste is one cycle; the copy and blur are not counted again.
     */
    public function test_copy_blur_paste_cycle(): void {
        $this->resetAfterTest();
        $result = risk_scorer::compute([
            $this->e('copy', 1000, 4, ['chars' => 158, 'intext' => true]),
            $this->e('tab_blur', 1500),
            $this->e('tab_focus', 23600),
            $this->e('paste', 24500, 4, ['chars' => 485, 'typed' => 0]),
        ], 2);
        $this->assertArrayHasKey('copy_blur_paste_cycle', $result['findings']);
        $this->assertArrayNotHasKey('question_copy', $result['findings']);
        $this->assertArrayNotHasKey('tab_blur', $result['findings']);
        $this->assertSame(22.1, $result['findings']['copy_blur_paste_cycle']['params']['away']);
        $this->assertSame('flagged', $result['status']);
    }

    /**
     * A very short or very long absence does not complete a cycle.
     */
    public function test_cycle_window(): void {
        $this->resetAfterTest();
        $result = risk_scorer::compute([
            $this->e('copy', 1000, 1, ['chars' => 40, 'intext' => true]),
            $this->e('tab_blur', 1100),
            $this->e('tab_focus', 2000),
            $this->e('paste', 2500, 1, ['chars' => 20, 'typed' => 5]),
        ], 1);
        $this->assertArrayNotHasKey('copy_blur_paste_cycle', $result['findings']);
        $this->assertArrayHasKey('question_copy', $result['findings']);
    }

    /**
     * Tab switches alone never leave "clean", whatever their number.
     */
    public function test_context_only(): void {
        $this->resetAfterTest();
        set_config('weight_tab_blur', 200, 'quizaccess_shield');
        $events = [];
        for ($i = 0; $i < 10; $i++) {
            $events[] = $this->e('tab_blur', $i * 10000);
        }
        $result = risk_scorer::compute($events, 1);
        $this->assertSame('clean', $result['status']);
        $this->assertSame(400, $result['score']);
    }

    /**
     * Occurrences are capped per finding.
     */
    public function test_caps(): void {
        $this->resetAfterTest();
        $events = [];
        for ($i = 0; $i < 20; $i++) {
            $events[] = $this->e('untrusted_input', $i, 1);
        }
        $result = risk_scorer::compute($events, 1);
        $this->assertSame(110, $result['score']);
        $this->assertSame(20, $result['findings']['untrusted_input']['count']);
    }

    /**
     * Reading speed, transcription and echo pastes.
     */
    public function test_behavioural_findings(): void {
        $this->resetAfterTest();
        $result = risk_scorer::compute([
            $this->e('answer_timing', 1, 1, ['words' => 60, 'dwell' => 900, 'moves' => 0]),
            $this->e('answer_timing', 2, 2, ['words' => 70, 'dwell' => 1100, 'moves' => 0]),
            $this->e('answer_timing', 3, 3, ['words' => 55, 'dwell' => 800, 'moves' => 2]),
            $this->e('typing_burst', 4, 7, ['chars' => 1700, 'wpm' => 128, 'backspace' => 0, 'ikicv' => 0.2,
                'sentencepauses' => 0]),
            $this->e('paste', 5, 7, ['chars' => 300, 'typed' => 40, 'zw' => true]),
        ], 1);
        $this->assertSame(
            ['count' => 3, 'words' => 62, 'dwell' => 0.9, 'zeropointer' => 2],
            $result['findings']['superhuman_speed']['params']
        );
        $this->assertArrayHasKey('transcription_typing', $result['findings']);
        $this->assertArrayHasKey('prompt_echo_paste', $result['findings']);
        $this->assertSame(135, $result['score']);
    }

    /**
     * Tier 3 marks heartbeat gaps for review even below the threshold.
     */
    public function test_tier3_gap(): void {
        $this->resetAfterTest();
        $events = [$this->e('heartbeat_gap', 1, 0, ['gap' => 70])];
        $this->assertSame('clean', risk_scorer::compute($events, 2)['status']);
        $this->assertSame('review', risk_scorer::compute($events, 3)['status']);
    }
}
