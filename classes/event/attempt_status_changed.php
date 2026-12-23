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
 * Event attempt_status_changed.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\event;

/**
 * Event attempt_status_changed.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_status_changed extends base {
    /**
     * Trigger for an attempt whose status changed. Automatic: userid 0, the student is the related user.
     *
     * @param \stdClass $row Shield attempt record with the new status
     * @param string $oldstatus
     * @return self|null
     */
    public static function fire_for(\stdClass $row, string $oldstatus): ?self {
        $cm = get_coursemodule_from_instance('quiz', $row->quizid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $event = self::create([
            'context' => \context_module::instance($cm->id),
            'objectid' => $row->id,
            'userid' => 0,
            'relateduserid' => $row->userid,
            'other' => [
                'automatic' => true,
                'attemptid' => (int)$row->attemptid,
                'oldstatus' => $oldstatus,
                'newstatus' => (string)$row->status,
                'score' => (int)$row->riskscore,
            ],
        ]);
        $event->trigger();
        return $event;
    }

    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'quizaccess_shield_attempts';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventattemptstatuschanged', 'quizaccess_shield');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The Shield status of quiz attempt with id '{$this->other['attemptid']}' "
            . "of the user with id '{$this->relateduserid}' changed automatically from "
            . "'{$this->other['oldstatus']}' to '{$this->other['newstatus']}' (score {$this->other['score']}).";
    }

    /**
     * Related URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url(
            '/mod/quiz/accessrule/shield/report.php',
            ['id' => $this->contextinstanceid, 'mode' => 'attempt', 'attempt' => $this->other['attemptid']]
        );
    }

    /**
     * Validate data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['attemptid'])) {
            throw new \coding_exception("The 'attemptid' value must be set in other.");
        }
        if (!isset($this->other['oldstatus'])) {
            throw new \coding_exception("The 'oldstatus' value must be set in other.");
        }
        if (!isset($this->other['newstatus'])) {
            throw new \coding_exception("The 'newstatus' value must be set in other.");
        }
        if (!isset($this->other['score'])) {
            throw new \coding_exception("The 'score' value must be set in other.");
        }
    }

    /**
     * Object id mapping for restore.
     *
     * @return int|array
     */
    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }

    /**
     * Other mapping for restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return ['attemptid' => ['db' => 'quiz_attempts', 'restore' => 'quiz_attempt']];
    }
}
