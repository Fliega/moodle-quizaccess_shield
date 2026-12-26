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
 * Tests for the live console and essay replay web services.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\external;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once(__DIR__ . '/../test_helper.php');

/**
 * Tests for quizaccess_shield_get_live_hints and quizaccess_shield_get_essay_replay.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\external\get_live_hints
 * @covers     \quizaccess_shield\external\get_essay_replay
 * @covers     \quizaccess_shield\local\live_feed
 */
final class live_and_replay_test extends \externallib_advanced_testcase {
    use \quizaccess_shield\test_helper;

    /**
     * Teachers see running attempts with rendered hints; students cannot call the service.
     */
    public function test_live_hints(): void {
        $this->resetAfterTest();
        [$course, $quiz, $cm] = $this->create_shield_quiz();
        [$student, $attempt] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$student->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_event((int)$attempt->id, 'decoy_option_selected', [], 1, 10);
        \quizaccess_shield\local\risk_scorer::rescore($row, 2);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('quizaccess_shield_get_live_hints', ['cmid' => $cm->id]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertCount(1, $response['data']['attempts']);
        $this->assertSame('flagged', $response['data']['attempts'][0]['status']);
        $this->assertSame('decoy_option_selected', $response['data']['hints'][0]['code']);
        $this->assertNotEmpty($response['data']['hints'][0]['summary']);

        $since = $response['data']['servertime'] + 10;
        $response = external_api::call_external_function(
            'quizaccess_shield_get_live_hints',
            ['cmid' => $cm->id, 'since' => $since]
        );
        $this->assertCount(0, $response['data']['hints']);

        $this->setUser($student);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('quizaccess_shield_get_live_hints', ['cmid' => $cm->id]);
        $this->assertTrue($response['error']);
    }

    /**
     * The replay sums typed and pasted growth and fires its event.
     */
    public function test_essay_replay(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        [, $attempt] = $this->start_attempt($course, $quiz);
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_snapshot((int)$attempt->id, 1, 100, 'typed', 1000);
        $generator->create_snapshot((int)$attempt->id, 1, 600, 'pasted', 11000);
        $generator->create_snapshot((int)$attempt->id, 1, 580, 'deleted', 21000);
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $sink = $this->redirectEvents();
        $response = external_api::call_external_function(
            'quizaccess_shield_get_essay_replay',
            ['attemptid' => $attempt->id, 'slot' => 1]
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame(100, $response['data']['typed']);
        $this->assertSame(500, $response['data']['pasted']);
        $this->assertSame(20000, $response['data']['snapshots'][2]['offset']);
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof \quizaccess_shield\event\essay_replay_viewed);
        $this->assertCount(1, $events);
    }

    /**
     * Names and hints with a "less than" sign do not stop the console, and overdue attempts stay in the list.
     */
    public function test_live_names_and_overdue(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, $cm] = $this->create_shield_quiz();
        // Names from an external user directory are not always cleaned.
        $user = $this->getDataGenerator()->create_user();
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $user->id]);
        $DB->set_field('user', 'lastname', 'Lee p<0.05 x', ['id' => $user->id]);
        [$student, $attempt] = $this->start_attempt($course, $quiz, $user);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$student->id);
        $this->getDataGenerator()->get_plugin_generator('quizaccess_shield')->create_event(
            (int)$attempt->id,
            'war_probe_hit',
            ['name' => 'Tool <b>one</b>, n<30 users']
        );
        \quizaccess_shield\local\risk_scorer::rescore($row, 2);
        $DB->set_field('quiz_attempts', 'state', 'overdue', ['id' => $attempt->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('quizaccess_shield_get_live_hints', ['cmid' => $cm->id]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertCount(1, $response['data']['attempts']);
        $this->assertTrue($response['data']['attempts'][0]['inprogress']);
        $this->assertStringContainsString('<b>Ann</b>', $response['data']['attempts'][0]['fullname']);
        $this->assertStringContainsString('p<0.05 x', $response['data']['attempts'][0]['fullname']);
        $this->assertStringContainsString('n<30 users', $response['data']['hints'][0]['summary']);
    }
}
