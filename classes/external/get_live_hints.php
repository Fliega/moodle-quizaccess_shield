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
 * External function quizaccess_shield_get_live_hints.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_shield\local\live_feed;

/**
 * Running attempts and new proctor hints for the live console.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_live_hints extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Quiz course module id'),
            'since' => new external_value(PARAM_INT, 'Only hints changed after this time', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get live state.
     *
     * @param int $cmid
     * @param int $since
     * @return array
     */
    public static function execute(int $cmid, int $since = 0): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'since' => $since]);
        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/shield:liveproctor', $context);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], 'id', MUST_EXIST);
        return live_feed::build($quiz, max(0, (int)$params['since']), $cm);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'attempts' => new external_multiple_structure(new external_single_structure([
                'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
                'userid' => new external_value(PARAM_INT, 'Student id'),
                'fullname' => new external_value(PARAM_RAW, 'Student name, not escaped'),
                'status' => new external_value(PARAM_ALPHA, 'clean, review or flagged'),
                'score' => new external_value(PARAM_INT, 'Risk score'),
                'inprogress' => new external_value(PARAM_BOOL, 'Attempt still running'),
                'stale' => new external_value(PARAM_BOOL, 'No heartbeat for longer than the gap threshold'),
                'bypass' => new external_value(PARAM_BOOL, 'Student receives unmodified markup'),
                'answered' => new external_value(PARAM_INT, 'Questions answered so far'),
                'total' => new external_value(PARAM_INT, 'Number of slots'),
                'codes' => new external_multiple_structure(
                    new external_value(PARAM_ALPHANUMEXT, 'Hint code'),
                    'Codes of all present hints of the attempt'
                ),
                'lastseen' => new external_value(PARAM_INT, 'Last telemetry time'),
            ])),
            'hints' => new external_multiple_structure(new external_single_structure([
                'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
                'code' => new external_value(PARAM_ALPHANUMEXT, 'Hint code'),
                'severity' => new external_value(PARAM_ALPHA, 'info, warning or critical'),
                'title' => new external_value(PARAM_RAW, 'Title, not escaped'),
                'summary' => new external_value(PARAM_RAW, 'Plain-language explanation, not escaped'),
                'slots' => new external_value(PARAM_SEQUENCE, 'Affected slots'),
                'weight' => new external_value(PARAM_INT, 'Score contribution'),
                'timemodified' => new external_value(PARAM_INT, 'Last change'),
            ])),
            'servertime' => new external_value(PARAM_INT, 'Server time of this answer, for the next since value'),
        ]);
    }
}
