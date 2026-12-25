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
 * Tests for the texts of the hints.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\hint_engine;

/**
 * Tests for hint_engine::render().
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\hint_engine
 */
final class hint_engine_test extends \advanced_testcase {
    /**
     * Attempts that end in the same second are "0 secs" apart, not "now" apart.
     */
    public function test_zero_seconds_read_as_a_length_of_time(): void {
        $this->resetAfterTest();
        $summary = function (string $code, array $params): string {
            return hint_engine::render((object)['hintcode' => $code, 'severity' => 'warning', 'params' => json_encode($params),
                'slots' => '', 'weight' => 30, 'timemodified' => 1])['summary'];
        };
        $this->assertStringContainsString('finished 0 secs apart', $summary('peer_collusion', ['shared' => 5, 'delta' => 0]));
        $this->assertStringContainsString('finished 40 secs apart', $summary('peer_collusion', ['shared' => 5, 'delta' => 40]));
        $this->assertStringContainsString(
            'lost focus for 0 secs',
            $summary('copy_blur_paste_cycle', ['slot' => 4, 'copychars' => 158, 'away' => 0.3, 'delay' => 0.9, 'chars' => 485,
                'kind' => 'paste'])
        );
    }
}
