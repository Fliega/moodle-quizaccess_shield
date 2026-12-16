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
 * Shared checks for student-side web services.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\external;

use core_external\external_api;
use quizaccess_shield\local\quiz_settings_store;

/**
 * Loads a quiz attempt and checks that it belongs to the current user.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_access {
    /**
     * Load and check an attempt of the current user.
     *
     * @param int $attemptid
     * @return array [\stdClass attempt, \stdClass cm, \context_module context, \stdClass|null settings]
     */
    public static function own_attempt(int $attemptid): array {
        global $DB, $USER;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, quiz, userid, state, preview', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        external_api::validate_context($context);
        if ((int)$attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('error_notyourattempt', 'quizaccess_shield');
        }
        $settings = quiz_settings_store::is_active((int)$attempt->quiz) ? quiz_settings_store::get((int)$attempt->quiz) : null;
        return [$attempt, $cm, $context, $settings];
    }
}
