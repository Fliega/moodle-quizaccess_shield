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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
     * @return int new course id
     */
    private function duplicate(\stdClass $course, bool $users): int {
        global $CFG, $USER;
        $bc = new \backup_controller(\backup::TYPE_1COURSE, $course->id, \backup::FORMAT_MOODLE, \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL, $USER->id);
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $folder = 'shieldtest' . ($users ? 'users' : 'nousers');
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->dataroot . '/temp/backup/' . $folder);
        $bc->destroy();
        $newid = \restore_dbops::create_new_course($course->fullname, $course->shortname . '_' . $folder, $course->category);
        $rc = new \restore_controller($folder, $newid, \backup::INTERACTIVE_NO, \backup::MODE_GENERAL, $USER->id,
            \backup::TARGET_NEW_COURSE);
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
}
