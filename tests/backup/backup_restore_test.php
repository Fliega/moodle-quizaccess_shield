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
 * Tests for backup and restore.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\backup;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once(__DIR__ . '/../test_helper.php');

/**
 * Backup and restore into a new course, with and without user data.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_quizaccess_shield_subplugin
 * @covers     \restore_quizaccess_shield_subplugin
 */
final class backup_restore_test extends \advanced_testcase {
    use \quizaccess_shield\test_helper;

    /**
     * Back up a course and restore it into a new one.
     *
     * @param \stdClass $course
     * @param bool $users
     * @param callable|null $between runs after the backup and before the restore
     * @return int new course id
     */
    private function duplicate(\stdClass $course, bool $users, ?callable $between = null): int {
        global $CFG, $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $folder = 'shieldtest' . ($users ? 'users' : 'nousers');
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->dataroot . '/temp/backup/' . $folder);
        $bc->destroy();
        if ($between) {
            $between();
        }
        $newid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_' . $folder, $course->category);
        $rc = new \restore_controller(
            $folder,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newid;
    }

    /**
     * Settings always come along; telemetry only with user data, attached to the new attempt.
     */
    public function test_backup_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 3, 'canvas' => 1, 'decoy' => 0]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_event((int)$attempt->id, 'webdriver');
        $generator->create_snapshot((int)$attempt->id, 1, 50, 'typed', 1000);
        \quizaccess_shield\local\risk_scorer::rescore($row, 3);

        $withusers = $this->duplicate($course, true);
        $newquiz = $DB->get_record('quiz', ['course' => $withusers], '*', MUST_EXIST);
        $settings = $DB->get_record('quizaccess_shield_settings', ['quizid' => $newquiz->id], '*', MUST_EXIST);
        $this->assertEquals(3, $settings->tier);
        $this->assertEquals(0, $settings->decoy);
        $newattempt = $DB->get_record('quiz_attempts', ['quiz' => $newquiz->id], '*', MUST_EXIST);
        $newrow = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $newattempt->id], '*', MUST_EXIST);
        $this->assertEquals($user->id, $newrow->userid);
        $this->assertSame('flagged', $newrow->status);
        $this->assertNotSame($row->hbkey, $newrow->hbkey);
        $this->assertSame(1, $DB->count_records('quizaccess_shield_events', ['attemptid' => $newattempt->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_shield_hints', ['attemptid' => $newattempt->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_shield_snapshots', ['attemptid' => $newattempt->id]));

        $nousers = $this->duplicate($course, false);
        $quiz3 = $DB->get_record('quiz', ['course' => $nousers], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('quizaccess_shield_settings', ['quizid' => $quiz3->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_attempts', ['quizid' => $quiz3->id]));
    }

    /**
     * Settings out of range in the file are brought into range.
     */
    public function test_restore_invalid_settings(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz] = $this->create_shield_quiz();
        $DB->set_field('quizaccess_shield_settings', 'tier', 77, ['quizid' => $quiz->id]);
        $DB->set_field('quizaccess_shield_settings', 'canvas', 9, ['quizid' => $quiz->id]);
        $newquiz = $DB->get_record('quiz', ['course' => $this->duplicate($course, false)], '*', MUST_EXIST);
        $settings = $DB->get_record('quizaccess_shield_settings', ['quizid' => $newquiz->id], '*', MUST_EXIST);
        $this->assertEquals(3, $settings->tier);
        $this->assertEquals(1, $settings->canvas);
    }

    /**
     * A collusion finding names the restored partner, or nobody when the partner is not part of the backup.
     */
    public function test_restore_collusion_partner(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        [$alice, $a1] = $this->start_attempt($course, $quiz);
        [$bob, $a2] = $this->start_attempt($course, $quiz);
        $outsider = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $pairs = [[$alice, $a1, $bob->id, $a2->id], [$bob, $a2, $outsider->id, $a2->id + 1000]];
        foreach ($pairs as [$user, $attempt, $partnerid, $partnerattemptid]) {
            $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
            $generator->create_event(
                (int)$attempt->id,
                'peer_collusion',
                ['partnerattemptid' => (int)$partnerattemptid, 'partneruserid' => (int)$partnerid, 'shared' => 4]
            );
            \quizaccess_shield\local\risk_scorer::rescore($row, 2);
        }

        // The account of the partner is another one by now, so the restore creates a new user.
        $newcourse = $this->duplicate($course, true, static function () use ($DB, $bob): void {
            $DB->update_record('user', (object)['id' => $bob->id, 'username' => 'renamed', 'email' => 'renamed@example.com']);
        });
        $newquiz = $DB->get_record('quiz', ['course' => $newcourse], '*', MUST_EXIST);
        $newalice = $DB->get_record('quiz_attempts', ['quiz' => $newquiz->id, 'userid' => $alice->id], '*', MUST_EXIST);
        $newbob = $DB->get_record_select('quiz_attempts', 'quiz = ? AND userid <> ?', [$newquiz->id, $alice->id], '*', MUST_EXIST);
        $this->assertNotEquals($bob->id, $newbob->userid);

        $partners = [[$newalice->id, (int)$newbob->userid, (int)$newbob->id], [$newbob->id, 0, 0]];
        foreach ($partners as [$attemptid, $partnerid, $partnerattemptid]) {
            $where = ['attemptid' => $attemptid];
            $evidence = json_decode($DB->get_field('quizaccess_shield_events', 'evidence', $where, MUST_EXIST), true);
            $this->assertSame($partnerid, $evidence['partneruserid']);
            $this->assertSame($partnerattemptid, $evidence['partnerattemptid']);
            $params = json_decode($DB->get_field('quizaccess_shield_hints', 'params', $where, MUST_EXIST), true);
            $this->assertSame($partnerid, $params['partner']);
        }
    }

    /**
     * A file that was edited by hand cannot store a state or a finding that would break the reports.
     */
    public function test_restore_edited_telemetry(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        $DB->set_field('quizaccess_shield_settings', 'canvas', 1, ['quizid' => $quiz->id]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $DB->set_field('quizaccess_shield_attempts', 'status', 'excellent', ['id' => $row->id]);
        $hint = ['attemptid' => $attempt->id, 'params' => '{}', 'slots' => '1', 'weight' => 5];
        $hint += ['timecreated' => 1, 'timemodified' => 1];
        $hints = [
            ['hintcode' => 'tab_blur', 'severity' => 'info'],
            ['hintcode' => 'webdriver', 'severity' => 'fatal'],
            ['hintcode' => 'bulk_paste', 'severity' => 'warning', 'slots' => '1; 2'],
            ['hintcode' => '<b>', 'severity' => 'info'],
        ];
        foreach ($hints as $values) {
            $DB->insert_record('quizaccess_shield_hints', (object)($values + $hint));
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_snapshot((int)$attempt->id, 1, 50, 'dictated', 1000);

        $newquiz = $DB->get_record('quiz', ['course' => $this->duplicate($course, true)], '*', MUST_EXIST);
        $this->assertEquals(0, $DB->get_field('quizaccess_shield_settings', 'canvas', ['quizid' => $newquiz->id]));
        $newrow = $DB->get_record('quizaccess_shield_attempts', ['quizid' => $newquiz->id], '*', MUST_EXIST);
        $this->assertSame('clean', $newrow->status);
        $codes = $DB->get_fieldset_select('quizaccess_shield_hints', 'hintcode', 'attemptid = ?', [$newrow->attemptid]);
        $this->assertSame(['tab_blur'], $codes);
        $this->assertSame('idle', $DB->get_field('quizaccess_shield_snapshots', 'deltatype', ['attemptid' => $newrow->attemptid]));
    }
}
