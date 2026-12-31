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
 * Tests for proctors: who may look at what, and who is told about a flagged attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/test_helper.php');

/**
 * Tests for proctors: who may look at what, and who is told about a flagged attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield
 * @covers     \quizaccess_shield\local\notifier
 * @covers     \quizaccess_shield\local\group_access
 * @covers     \quizaccess_shield\local\live_feed
 */
final class proctor_test extends \advanced_testcase {
    use test_helper;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Quiz. */
    private \stdClass $quiz;

    /** @var \stdClass Course module of the quiz. */
    private \stdClass $cm;

    /**
     * Quiz with one flagged attempt.
     *
     * @param array $user names of the student
     * @return int id of the attempt
     */
    private function create_flagged_attempt(array $user = []): int {
        [$student, $attempt] = $this->start_attempt($this->course, $this->quiz, $this->getDataGenerator()->create_user($user));
        $row = local\attempt_manager::ensure((int)$this->quiz->id, (int)$attempt->id, (int)$student->id);
        $this->getDataGenerator()->get_plugin_generator('quizaccess_shield')->create_event((int)$attempt->id, 'webdriver');
        local\risk_scorer::rescore($row, 2);
        return (int)$attempt->id;
    }

    /**
     * A person who has been given one capability of the plugin and nothing else.
     *
     * @param string $capability
     * @return \stdClass user
     */
    private function create_person_with(string $capability): \stdClass {
        $generator = $this->getDataGenerator();
        $roleid = $generator->create_role();
        assign_capability($capability, CAP_ALLOW, $roleid, \context_course::instance($this->course->id));
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $this->course->id, $roleid);
        return $user;
    }

    /**
     * Messages sent about an attempt.
     *
     * @param int $attemptid
     * @return \stdClass[] by user id
     */
    private function notify(int $attemptid): array {
        $sink = $this->redirectMessages();
        $sent = local\notifier::send($attemptid);
        $messages = array_column($sink->get_messages(), null, 'useridto');
        $sink->close();
        $this->assertCount($sent, $messages);
        return $messages;
    }

    /**
     * Create the quiz.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        [$this->course, $this->quiz, $this->cm] = $this->create_shield_quiz();
    }

    /**
     * The quiz page offers each person the page that opens for that person.
     */
    public function test_links_on_the_quiz_page(): void {
        $people = [
            'report.php?id=' . $this->cm->id . '"' => $this->create_person_with('quizaccess/shield:viewreports'),
            'mode=live' => $this->create_person_with('quizaccess/shield:liveproctor'),
        ];
        foreach ($people as $address => $person) {
            $this->setUser($person);
            $quizobj = \mod_quiz\quiz_settings::create($this->quiz->id, $person->id);
            $description = \quizaccess_shield::make($quizobj, time(), false)->description();
            $this->assertCount(2, $description);
            $this->assertStringContainsString($address, $description[1]);
        }
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
        $quizobj = \mod_quiz\quiz_settings::create($this->quiz->id, $student->id);
        $this->assertCount(1, \quizaccess_shield::make($quizobj, time(), false)->description());
    }

    /**
     * The link in a notification leads to the attempt, or to the console for somebody who may not open the reports.
     */
    public function test_link_in_the_notification(): void {
        $attemptid = $this->create_flagged_attempt();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $proctor = $this->create_person_with('quizaccess/shield:liveproctor');
        $messages = $this->notify($attemptid);
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('mode=attempt&attempt=' . $attemptid, $messages[$teacher->id]->contexturl);
        $this->assertStringContainsString('mode=attempt', $messages[$teacher->id]->fullmessage);
        $this->assertStringEndsWith('mode=live', $messages[$proctor->id]->contexturl);
        $this->assertStringNotContainsString('mode=attempt', $messages[$proctor->id]->fullmessage);
    }

    /**
     * Somebody whose enrolment was suspended or has ended is not told about students any more.
     */
    public function test_no_notification_without_access_to_the_course(): void {
        global $DB;
        $attemptid = $this->create_flagged_attempt();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $suspended = $generator->create_and_enrol($this->course, 'editingteacher', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $ended = $generator->create_and_enrol($this->course, 'editingteacher', null, 'manual', 0, time() - DAYSECS);
        $this->assertEquals([$teacher->id], array_keys($this->notify($attemptid)));
        // With an active enrolment, both would get it.
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $suspended->id]);
        $DB->set_field('user_enrolments', 'timeend', 0, ['userid' => $ended->id]);
        $this->assertCount(3, $this->notify($attemptid));
    }

    /**
     * Special characters in names are written once, as somebody typed them.
     */
    public function test_names_in_the_notification(): void {
        global $DB;
        $DB->set_field('quiz', 'name', 'Risk & control', ['id' => $this->quiz->id]);
        $attemptid = $this->create_flagged_attempt(['firstname' => 'Aoife', 'lastname' => "O'Brien & Sons"]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $message = $this->notify($attemptid)[$teacher->id];
        $this->assertStringContainsString("O'Brien & Sons in Risk & control", $message->subject);
        $this->assertStringContainsString("O'Brien & Sons in Risk & control", $message->fullmessage);
    }

    /**
     * An attempt that is no longer flagged, or no longer there, is not reported by a task that ran late.
     */
    public function test_task_that_runs_late(): void {
        global $DB;
        $attemptid = $this->create_flagged_attempt();
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $DB->set_field('quizaccess_shield_attempts', 'status', 'review', ['attemptid' => $attemptid]);
        $this->assertSame([], $this->notify($attemptid));
        $DB->set_field('quizaccess_shield_attempts', 'status', 'flagged', ['attemptid' => $attemptid]);
        $this->assertCount(1, $this->notify($attemptid));
        local\attempt_manager::delete_attempts([$attemptid]);
        $this->assertSame([], $this->notify($attemptid));
    }

    /**
     * A flagged attempt queues one message, also when more findings follow before cron runs. Silent telemetry queues none.
     */
    public function test_one_message_per_flagged_attempt(): void {
        foreach ([1 => 0, 2 => 1] as $tier => $expected) {
            [$student, $attempt] = $this->start_attempt($this->course, $this->quiz);
            $row = local\attempt_manager::ensure((int)$this->quiz->id, (int)$attempt->id, (int)$student->id);
            $settings = (object)['tier' => $tier];
            foreach (['webdriver', 'decoy_option_selected'] as $i => $type) {
                local\recorder::process($row, $settings, [['type' => $type, 'time' => 1000 + $i]], null);
            }
            $this->assertCount($expected, \core\task\manager::get_adhoc_tasks(task\notify_flagged::class));
        }
    }

    /**
     * Groups that only serve messaging, groups with hidden members and groups outside the grouping open no attempts.
     *
     * @dataProvider groups_without_access
     * @param array $group settings of the common group
     * @param bool $othergrouping whether the quiz is limited to a grouping without this group
     */
    public function test_common_group_that_does_not_count(array $group, bool $othergrouping): void {
        global $DB;
        $attemptid = $this->create_flagged_attempt();
        $studentid = (int)$DB->get_field('quiz_attempts', 'userid', ['id' => $attemptid]);
        $generator = $this->getDataGenerator();
        $tutor = $generator->create_and_enrol($this->course, 'teacher');
        $values = ['groupmode' => SEPARATEGROUPS, 'id' => $this->cm->id];
        if ($othergrouping) {
            $values['groupingid'] = $generator->create_grouping(['courseid' => $this->course->id])->id;
        }
        $DB->update_record('course_modules', (object)$values);
        rebuild_course_cache($this->course->id, true);
        $cm = get_coursemodule_from_id('quiz', $this->cm->id, 0, false, MUST_EXIST);
        $common = $generator->create_group(['courseid' => $this->course->id] + $group);
        foreach ([$tutor->id, $studentid] as $userid) {
            $generator->create_group_member(['groupid' => $common->id, 'userid' => $userid]);
        }

        $this->setUser($tutor);
        $this->assertFalse(local\group_access::can_see($cm, $studentid));
        $this->assertSame([], local\live_feed::build($this->quiz, 0, $cm)['attempts']);
        $this->assertSame(0, local\attempt_manager::counts($cm)['attempts']);
        $this->assertArrayNotHasKey($tutor->id, $this->notify($attemptid));

        // A normal common group does open them.
        $real = $generator->create_group(['courseid' => $this->course->id]);
        if ($othergrouping) {
            $generator->create_grouping_group(['groupingid' => $values['groupingid'], 'groupid' => $real->id]);
        }
        foreach ([$tutor->id, $studentid] as $userid) {
            $generator->create_group_member(['groupid' => $real->id, 'userid' => $userid]);
        }
        $this->assertTrue(local\group_access::can_see($cm, $studentid));
        $this->assertCount(1, local\live_feed::build($this->quiz, 0, $cm)['attempts']);
        $this->assertArrayHasKey($tutor->id, $this->notify($attemptid));
    }

    /**
     * Groups that two people share without one being allowed to see the attempts of the other.
     *
     * @return array[]
     */
    public static function groups_without_access(): array {
        return [
            'messaging only' => [['participation' => 0], false],
            'hidden membership' => [['visibility' => GROUPS_VISIBILITY_NONE, 'participation' => 0], false],
            'other grouping' => [[], true],
        ];
    }

    /**
     * A finding that was replaced by a more exact one is no longer in the list the console keeps.
     */
    public function test_console_knows_replaced_findings(): void {
        [$student, $attempt] = $this->start_attempt($this->course, $this->quiz);
        $row = local\attempt_manager::ensure((int)$this->quiz->id, (int)$attempt->id, (int)$student->id);
        $settings = (object)['tier' => 2];
        $codes = function (): array {
            $attempts = external\get_live_hints::execute((int)$this->cm->id)['attempts'];
            sort($attempts[0]['codes']);
            return $attempts[0]['codes'];
        };
        $this->setAdminUser();
        $event = static fn(string $type, int $time, array $data = []): array
            => ['type' => $type, 'slot' => 1, 'time' => $time, 'data' => json_encode($data)];

        local\recorder::process($row, $settings, [$event('copy', 1000, ['chars' => 80, 'intext' => true]),
            $event('tab_blur', 2000)], null);
        $this->assertSame(['question_copy', 'tab_blur'], $codes());
        local\recorder::process($row, $settings, [$event('tab_focus', 12000), $event('paste', 14000, ['chars' => 40])], null);
        $this->assertSame(['copy_blur_paste_cycle'], $codes());
    }
}
