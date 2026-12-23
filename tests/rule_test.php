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
 * Tests for the access rule.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/shield/rule.php');
require_once(__DIR__ . '/test_helper.php');

/**
 * Tests for the rule class and per-quiz settings.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield
 * @covers     \quizaccess_shield\local\quiz_settings_store
 * @covers     \quizaccess_shield\local\attempt_manager
 */
final class rule_test extends \advanced_testcase {
    use test_helper;

    /**
     * make() returns a rule only when Shield is on for the quiz and the site.
     */
    public function test_make(): void {
        $this->resetAfterTest();
        [, $quiz] = $this->create_shield_quiz();
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
        $this->assertInstanceOf(\quizaccess_shield::class, \quizaccess_shield::make($quizobj, time(), false));
        set_config('enabled', 0, 'quizaccess_shield');
        $this->assertNull(\quizaccess_shield::make($quizobj, time(), false));
        set_config('enabled', 1, 'quizaccess_shield');
        local\quiz_settings_store::save((int)$quiz->id, ['enabled' => 0]);
        $this->assertNull(\quizaccess_shield::make(\mod_quiz\quiz_settings::create($quiz->id), time(), false));
    }

    /**
     * Canvas is only kept for tier 3; deleting the quiz removes everything.
     */
    public function test_settings_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2, 'canvas' => 1]);
        $this->assertEquals(0, local\quiz_settings_store::get((int)$quiz->id)->canvas);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        \quizaccess_shield::delete_settings($quiz);
        $this->assertFalse($DB->record_exists('quizaccess_shield_settings', ['quizid' => $quiz->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_attempts', ['quizid' => $quiz->id]));
    }

    /**
     * Client configuration stays below the js_call_amd() limit and hides anti-scraping for bypass users.
     */
    public function test_client_config(): void {
        $this->resetAfterTest();
        [$course, $quiz, $cm] = $this->create_shield_quiz(['tier' => 3, 'canvas' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $settings = local\quiz_settings_store::get((int)$quiz->id);
        $config = local\attempt_manager::client_config($row, $settings, (int)$cm->id, false, true);
        $this->assertLessThan(1024, strlen(json_encode($config)));
        $this->assertSame(1, $config['f']['cv']);
        $this->assertSame(100, strlen($config['b']));
        $bypass = local\attempt_manager::client_config($row, $settings, (int)$cm->id, true, true);
        $this->assertArrayNotHasKey('s', $bypass);
        $this->assertSame([], $bypass['f']);
    }
}
