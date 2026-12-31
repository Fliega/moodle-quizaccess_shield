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
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\hint_engine;
use quizaccess_shield\local\signals;

/**
 * Tests for hint_engine::render().
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Every finding has a title and an explanation without gaps, with the least and with the most that can be stored for it.
     */
    public function test_every_finding_can_be_explained(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $partner = $this->getDataGenerator()->create_user(['firstname' => 'Aoife', 'lastname' => "O'Brien"]);
        $full = json_encode(['count' => 2, 'origin' => 'moz-extension://abc', 'name' => 'Tool n<30', 'synthetic' => 1, 'slot' => 3,
            'copychars' => 80, 'away' => 12.4, 'delay' => 1.5, 'kind' => 'paste', 'chars' => 300, 'wpm' => 190, 'gap' => 95,
            'words' => 64, 'dwell' => 0.9, 'zeropointer' => 3, 'shared' => 4, 'delta' => 0, 'partner' => (int)$partner->id]);
        foreach (array_keys(signals::FINDINGS) as $code) {
            foreach (['', $full] as $params) {
                $hint = (object)['hintcode' => $code, 'severity' => signals::severity($code), 'params' => $params,
                    'slots' => $params ? '1,3' : null, 'weight' => 5, 'timemodified' => 1];
                $rendered = hint_engine::render($hint);
                $this->assertNotSame(get_string('hint_unknown_title', 'quizaccess_shield'), $rendered['title'], $code);
                $this->assertDoesNotMatchRegularExpression('/\{\$a|\[\[/', $rendered['title'] . $rendered['summary'], $code);
            }
            if ($code === 'peer_collusion') {
                $this->assertStringContainsString("Aoife O'Brien", $rendered['summary']);
            }
        }
        $unknown = (object)['hintcode' => 'from_the_future', 'severity' => 'info', 'params' => null, 'slots' => null, 'weight' => 0,
            'timemodified' => 1];
        $this->assertSame(get_string('hint_unknown_title', 'quizaccess_shield'), hint_engine::render($unknown)['title']);
    }
}
