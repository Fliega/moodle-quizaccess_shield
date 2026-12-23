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
 * Backup of Shield settings and attempt telemetry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Backs up per-quiz settings, and with user data the telemetry of each attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_quizaccess_shield_subplugin extends backup_mod_quiz_access_subplugin {
    /**
     * Quiz-level settings.
     *
     * @return backup_subplugin_element
     */
    protected function define_quiz_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $settings = new backup_nested_element(
            'quizaccess_shield_settings',
            null,
            ['enabled', 'tier', 'honeypot', 'decoy', 'scramble', 'canvas']
        );
        $subplugin->add_child($wrapper);
        $wrapper->add_child($settings);
        $settings->set_source_table('quizaccess_shield_settings', ['quizid' => backup::VAR_ACTIVITYID]);
        return $subplugin;
    }

    /**
     * Attempt-level telemetry (only present when user data is included, as attempts are).
     *
     * @return backup_subplugin_element
     */
    protected function define_attempt_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $attempt = new backup_nested_element('quizaccess_shield_attempt', ['id'], [
            'userid', 'riskscore', 'status', 'heartbeatcount', 'heartbeatgaps', 'lastheartbeat', 'canaryseed', 'bypass',
            'eventcount', 'snapshotcount', 'timecreated', 'timemodified',
        ]);
        $event = new backup_nested_element(
            'quizaccess_shield_event',
            ['id'],
            ['eventtype', 'qtype', 'slot', 'weight', 'evidence', 'clientms', 'timecreated']
        );
        $hint = new backup_nested_element(
            'quizaccess_shield_hint',
            ['id'],
            ['hintcode', 'severity', 'params', 'slots', 'weight', 'timecreated', 'timemodified']
        );
        $snapshot = new backup_nested_element(
            'quizaccess_shield_snapshot',
            ['id'],
            ['slot', 'charcount', 'deltatype', 'wpmestimate', 'clientms', 'timecreated']
        );

        $subplugin->add_child($wrapper);
        $wrapper->add_child($attempt);
        $attempt->add_child($event);
        $attempt->add_child($hint);
        $attempt->add_child($snapshot);

        $attempt->set_source_table('quizaccess_shield_attempts', ['attemptid' => backup::VAR_PARENTID]);
        foreach (['events' => $event, 'hints' => $hint, 'snapshots' => $snapshot] as $table => $element) {
            $element->set_source_sql("SELECT x.*
                                        FROM {quizaccess_shield_{$table}} x
                                        JOIN {quizaccess_shield_attempts} sa ON sa.attemptid = x.attemptid
                                       WHERE sa.id = ?", [backup::VAR_PARENTID]);
        }
        $attempt->annotate_ids('user', 'userid');
        return $subplugin;
    }
}
