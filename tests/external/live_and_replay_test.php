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
 * @copyright  2026 Fliega {@link http://fliega.com}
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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * A very long essay is drawn with fewer points, but to its end, and no paste gets lost.
     */
    public function test_replay_of_a_very_long_essay(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        [, $attempt] = $this->start_attempt($course, $quiz);
        $records = [];
        for ($i = 1; $i <= 3101; $i++) {
            $ispaste = $i === 2000;
            $records[] = (object)['attemptid' => $attempt->id, 'slot' => 1, 'deltatype' => $ispaste ? 'pasted' : 'typed',
                'charcount' => $i * 10 + ($i >= 2000 ? 990 : 0), 'wpmestimate' => 12, 'clientms' => $i * 10000, 'timecreated' => 1];
        }
        $DB->insert_records('quizaccess_shield_snapshots', $records);
        $this->setAdminUser();
        $data = get_essay_replay::execute((int)$attempt->id, 1);
        $this->assertLessThanOrEqual(get_essay_replay::MAX_SNAPSHOTS, count($data['snapshots']));
        $last = end($data['snapshots']);
        $this->assertSame(32000, $last['chars']);
        $this->assertSame(31000000, $last['offset']);
        $this->assertSame(1000, $data['pasted']);
        $this->assertSame(31000, $data['typed']);
        $this->assertCount(1, array_keys(array_column($data['snapshots'], 'delta'), 'pasted'));
    }

    /**
     * The replay is for people who may read the reports of this quiz. The student and teachers of other courses are refused.
     */
    public function test_who_may_replay(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        [$student, $attempt] = $this->start_attempt($course, $quiz);
        $generator = $this->getDataGenerator();
        $people = [
            'student' => [$student, false],
            'classmate' => [$generator->create_and_enrol($course, 'student'), false],
            'tutor' => [$generator->create_and_enrol($course, 'teacher'), true],
            'teacher of another course' => [$generator->create_and_enrol($generator->create_course(), 'editingteacher'), false],
            'guest' => [guest_user(), false],
        ];
        foreach ($people as $name => [$person, $allowed]) {
            $this->setUser($person);
            try {
                get_essay_replay::execute((int)$attempt->id, 1);
                $this->assertTrue($allowed, $name);
            } catch (\moodle_exception $e) {
                $this->assertFalse($allowed, "$name: " . $e->getMessage());
            }
        }
    }

    /**
     * The console lists people who are writing now or have just finished, with their progress. Previews of teachers are left out.
     */
    public function test_who_is_in_the_console(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, $cm] = $this->create_shield_quiz(['tier' => 2]);
        $attempts = [];
        foreach (['writing', 'silent', 'finished', 'finished long ago', 'preview'] as $name) {
            [$user, $attempts[$name]] = $this->start_attempt($course, $quiz);
            \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempts[$name]->id, (int)$user->id);
        }
        $beat = static fn(string $name, int $ago) => $DB->set_field(
            'quizaccess_shield_attempts',
            'lastheartbeat',
            time() - $ago,
            ['attemptid' => $attempts[$name]->id]
        );
        $beat('writing', 5);
        $beat('silent', 600);
        $this->finish_attempt((int)$attempts['finished']->id, time() - 60);
        $this->finish_attempt((int)$attempts['finished long ago']->id, time() - 3600);
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $attempts['preview']->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_event((int)$attempts['writing']->id, 'answer', [], 1);
        $generator->create_event((int)$attempts['writing']->id, 'answer', [], 1);

        $this->setAdminUser();
        $rows = array_column(get_live_hints::execute((int)$cm->id)['attempts'], null, 'attemptid');
        $this->assertEqualsCanonicalizing(
            [(int)$attempts['writing']->id, (int)$attempts['silent']->id, (int)$attempts['finished']->id],
            array_keys($rows)
        );
        $writing = $rows[$attempts['writing']->id];
        $this->assertSame([1, 1], [$writing['answered'], $writing['total']]);
        $this->assertSame([false, true], [$writing['stale'], $writing['inprogress']]);
        $this->assertTrue($rows[$attempts['silent']->id]['stale']);
        $this->assertFalse($rows[$attempts['finished']->id]['inprogress']);
    }
}
