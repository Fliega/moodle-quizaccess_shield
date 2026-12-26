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
 * Tests for scheduled tasks and the cohort analysis.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/test_helper.php');

/**
 * Tests for cleanup, signature sync and cohort analysis.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\task\cleanup_logs
 * @covers     \quizaccess_shield\task\sync_signatures
 * @covers     \quizaccess_shield\local\collusion_analyzer
 */
final class tasks_test extends \advanced_testcase {
    use test_helper;

    /**
     * Expired and orphaned records are removed.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $DB->set_field('quizaccess_shield_attempts', 'timemodified', time() - 400 * DAYSECS, ['id' => $row->id]);
        $DB->insert_record('quizaccess_shield_attempts', (object)['quizid' => $quiz->id, 'attemptid' => 999999,
            'userid' => $user->id, 'hbkey' => 'k', 'hbnonce' => 'n', 'canaryseed' => 's', 'timecreated' => time(),
            'timemodified' => time()]);
        $this->expectOutputRegex('/removed 1 expired and 1 orphaned/');
        (new task\cleanup_logs())->execute();
        $this->assertSame(0, $DB->count_records('quizaccess_shield_attempts'));
    }

    /**
     * Without a feed URL the sync does nothing.
     */
    public function test_sync_without_feed(): void {
        $this->resetAfterTest();
        $this->expectOutputRegex('/no signature feed/');
        (new task\sync_signatures())->execute();
    }

    /**
     * The analysis runs on finished attempts without errors, and subnets compare as expected.
     */
    public function test_collusion(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        foreach ([1, 2, 3] as $i) {
            [, $attempt] = $this->start_attempt($course, $quiz);
            $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
            // Moodle 5.0 split finishing into submit and grade; 4.5 has process_finish().
            if (method_exists($attemptobj, 'process_submit')) {
                $attemptobj->process_submit(time(), false);
                $attemptobj->process_grade_submission(time());
            } else {
                $attemptobj->process_finish(time(), false);
            }
        }
        $result = local\collusion_analyzer::analyse((int)$quiz->id);
        $this->assertSame(3, $result['attempts']);
        $this->assertTrue(local\collusion_analyzer::same_subnet('10.1.2.3', '10.1.2.99'));
        $this->assertFalse(local\collusion_analyzer::same_subnet('10.1.2.3', '10.1.3.3'));
        $this->assertFalse(local\collusion_analyzer::same_subnet('::1', '::1'));
    }

    /**
     * Addresses come from the log entries around the end of the attempts, not from the whole log.
     */
    public function test_submit_ips(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        $attempts = [
            7 => (object)['id' => 7, 'timefinish' => $now - 100],
            8 => (object)['id' => 8, 'timefinish' => $now - 5000],
            9 => (object)['id' => 9, 'timefinish' => $now],
        ];
        $entries = [[7, '10.0.0.7', $now - 99], [8, '10.0.0.8', $now - 5001], [9, '10.0.0.9', $now - 30 * DAYSECS]];
        foreach ($entries as [$attemptid, $ip, $time]) {
            $DB->insert_record('logstore_standard_log', (object)[
                'eventname' => '\mod_quiz\event\attempt_submitted', 'component' => 'mod_quiz', 'action' => 'submitted',
                'target' => 'attempt', 'objecttable' => 'quiz_attempts', 'objectid' => $attemptid, 'crud' => 'u', 'edulevel' => 2,
                'contextid' => SYSCONTEXTID, 'contextlevel' => CONTEXT_SYSTEM, 'contextinstanceid' => 0, 'userid' => 2,
                'timecreated' => $time, 'ip' => $ip,
            ]);
        }
        $method = new \ReflectionMethod(local\collusion_analyzer::class, 'submit_ips');
        $this->assertEquals([7 => '10.0.0.7', 8 => '10.0.0.8'], $method->invoke(null, $attempts));
        $this->assertSame([], $method->invoke(null, []));
    }
}
