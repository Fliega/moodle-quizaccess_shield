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
 * Tests that installed tables match install.xml.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use core_external\external_api;
use core_reportbuilder\external\systemreports\retrieve;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\heatmap;
use quizaccess_shield\local\notifier;
use quizaccess_shield\local\risk_scorer;
use quizaccess_shield\reportbuilder\local\systemreports\attempts;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/test_helper.php');

/**
 * Teachers only see attempts of their quiz and, with separate groups, of their groups.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\group_access
 * @covers     \quizaccess_shield\local\heatmap
 * @covers     \quizaccess_shield\local\live_feed
 * @covers     \quizaccess_shield\local\notifier
 * @covers     \quizaccess_shield\external\get_essay_replay
 * @covers     \quizaccess_shield\external\get_live_hints
 * @covers     \quizaccess_shield\reportbuilder\local\systemreports\attempts
 */
final class group_access_test extends \advanced_testcase {
    use test_helper;

    /** @var \stdClass Course module of a quiz with separate groups. */
    private \stdClass $cm;

    /** @var \stdClass[] Students, one per group. */
    private array $students = [];

    /** @var \stdClass[] Attempts of the students. */
    private array $attempts = [];

    /** @var \stdClass[] Non-editing teachers, one per group. */
    private array $teachers = [];

    /** @var \stdClass Editing teacher, who may access all groups. */
    private \stdClass $editingteacher;

    /**
     * Create a quiz with two groups. The student of each group has a flagged attempt and is the collusion partner of the other.
     */
    private function create_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        [$course, $quiz, $cm] = $this->create_shield_quiz(['tier' => 2]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $cm->id]);
        rebuild_course_cache($course->id, true);
        $this->cm = get_coursemodule_from_id('quiz', $cm->id, 0, false, MUST_EXIST);
        foreach (['Keller', 'Nair'] as $i => $lastname) {
            $student = $generator->create_user(['firstname' => 'Sam', 'lastname' => $lastname]);
            [$this->students[$i], $this->attempts[$i]] = $this->start_attempt($course, $quiz, $student);
            $this->teachers[$i] = $generator->create_and_enrol($course, 'teacher');
            $group = $generator->create_group(['courseid' => $course->id]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->teachers[$i]->id]);
        }
        $this->editingteacher = $generator->create_and_enrol($course, 'editingteacher');
        foreach ($this->attempts as $i => $attempt) {
            $row = attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$this->students[$i]->id);
            $shield = $generator->get_plugin_generator('quizaccess_shield');
            $shield->create_event((int)$attempt->id, 'decoy_option_selected', [], 1, 10);
            $shield->create_event((int)$attempt->id, 'copy', ['chars' => 30], 1, 20);
            $shield->create_event((int)$attempt->id, 'peer_collusion', ['partnerattemptid' => (int)$this->attempts[1 - $i]->id,
                'partneruserid' => (int)$this->students[1 - $i]->id, 'shared' => 4]);
            risk_scorer::rescore($row, 2);
        }
    }

    /**
     * Load the attempts report the way a browser or a client can, with parameters of its own choice.
     *
     * @param int $cmid
     * @param array $parameters
     * @return array Keys: total (number of rows) and text (all cells).
     */
    private function report(int $cmid, array $parameters = []): array {
        $list = [];
        foreach ($parameters as $name => $value) {
            $list[] = ['name' => $name, 'value' => (string)$value];
        }
        $context = ['contextid' => \context_module::instance($cmid)->id];
        $result = retrieve::execute(attempts::class, $context, 'quizaccess_shield', '', 0, $list);
        $result = external_api::clean_returnvalue(retrieve::execute_returns(), $result);
        return ['total' => $result['data']['totalrowcount'], 'text' => json_encode($result['data']['rows'])];
    }

    /**
     * The attempts report ignores a quiz id sent by the client.
     */
    public function test_report_of_another_quiz(): void {
        $this->resetAfterTest();
        $quizzes = [];
        foreach (['Keller', 'Nair'] as $lastname) {
            [$course, $quiz, $cm] = $this->create_shield_quiz();
            $student = $this->getDataGenerator()->create_user(['firstname' => 'Sam', 'lastname' => $lastname]);
            [, $attempt] = $this->start_attempt($course, $quiz, $student);
            attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$student->id);
            $quizzes[] = [$course, $quiz, $cm];
        }
        $this->setUser($this->getDataGenerator()->create_and_enrol($quizzes[0][0], 'teacher'));
        $report = $this->report((int)$quizzes[0][2]->id, ['quizid' => $quizzes[1][1]->id, 'cmid' => $quizzes[0][2]->id]);
        $this->assertSame(1, $report['total']);
        $this->assertStringContainsString('Keller', $report['text']);
        $this->assertStringNotContainsString('Nair', $report['text']);
    }

    /**
     * Report, counts and heatmap contain the students of the own group, or all with access to all groups.
     */
    public function test_reports(): void {
        $this->create_groups();
        $this->setUser($this->teachers[0]);
        $report = $this->report((int)$this->cm->id);
        $this->assertSame(1, $report['total']);
        $this->assertStringContainsString('Keller', $report['text']);
        $this->assertStringNotContainsString('Nair', $report['text']);
        $this->assertSame(['attempts' => 1, 'review' => 0, 'flagged' => 1], attempt_manager::counts($this->cm));
        $this->assertSame(1, heatmap::build((int)$this->cm->instance, $this->cm)['total']);

        $this->setUser($this->editingteacher);
        $this->assertSame(2, $this->report((int)$this->cm->id)['total']);
        $this->assertSame(2, attempt_manager::counts($this->cm)['attempts']);
        $this->assertSame(2, heatmap::build((int)$this->cm->instance, $this->cm)['total']);

        // A teacher without a group sees nobody.
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->cm->course), 'teacher'));
        $this->assertSame(0, $this->report((int)$this->cm->id)['total']);
        $this->assertSame(0, attempt_manager::counts($this->cm)['attempts']);
    }

    /**
     * The live console shows the own group and does not name a collusion partner of another group.
     */
    public function test_live_console(): void {
        $this->create_groups();
        $this->setUser($this->teachers[0]);
        $result = external_api::clean_returnvalue(
            external\get_live_hints::execute_returns(),
            external\get_live_hints::execute((int)$this->cm->id)
        );
        $this->assertSame([(int)$this->attempts[0]->id], array_column($result['attempts'], 'attemptid'));
        $this->assertContains('peer_collusion', array_column($result['hints'], 'code'));
        $this->assertStringNotContainsString('Nair', json_encode($result));

        $this->setUser($this->editingteacher);
        $result = external\get_live_hints::execute((int)$this->cm->id);
        $this->assertCount(2, $result['attempts']);
        $this->assertStringContainsString('Nair', json_encode(array_column($result['hints'], 'summary')));
    }

    /**
     * The essay replay of a student of another group is refused.
     */
    public function test_essay_replay(): void {
        $this->create_groups();
        $this->setUser($this->teachers[0]);
        external\get_essay_replay::execute((int)$this->attempts[0]->id, 1);
        $this->expectException(\required_capability_exception::class);
        external\get_essay_replay::execute((int)$this->attempts[1]->id, 1);
    }

    /**
     * Teachers of another group are not notified about a student.
     */
    public function test_notifications(): void {
        $this->preventResetByRollback();
        $this->create_groups();
        $sink = $this->redirectMessages();
        notifier::send((int)$this->attempts[0]->id);
        $recipients = array_map('intval', array_column($sink->get_messages(), 'useridto'));
        $this->assertEqualsCanonicalizing([(int)$this->teachers[0]->id, (int)$this->editingteacher->id], $recipients);
    }
}
