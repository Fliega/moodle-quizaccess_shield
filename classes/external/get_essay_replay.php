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
 * External function quizaccess_shield_get_essay_replay.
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
use quizaccess_shield\event\essay_replay_viewed;
use quizaccess_shield\local\group_access;

/**
 * Essay construction timeline of one question in an attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_essay_replay extends external_api {
    /** Max snapshots returned. */
    public const MAX_SNAPSHOTS = 1500;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'slot' => new external_value(PARAM_INT, 'Question slot'),
        ]);
    }

    /**
     * Get the timeline.
     *
     * @param int $attemptid
     * @param int $slot
     * @return array
     */
    public static function execute(int $attemptid, int $slot): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['attemptid' => $attemptid, 'slot' => $slot]);
        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid']], 'id, quiz, userid', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/shield:viewreports', $context);
        group_access::require_can_see($cm, (int)$attempt->userid);

        $records = $DB->get_records(
            'quizaccess_shield_snapshots',
            ['attemptid' => $attempt->id, 'slot' => $params['slot']],
            'clientms ASC, id ASC',
            'id, charcount, deltatype, wpmestimate, clientms'
        );
        // A very long essay is drawn with fewer points, but to its end, and the sums always count all of it.
        $step = (int)ceil(count($records) / self::MAX_SNAPSHOTS);
        $waspasted = false;
        $position = 0;
        $snapshots = [];
        $start = null;
        $typed = 0;
        $pasted = 0;
        $previous = 0;
        foreach ($records as $record) {
            $start = $start ?? (int)$record->clientms;
            $growth = max(0, (int)$record->charcount - $previous);
            if ($record->deltatype === 'pasted') {
                $pasted += $growth;
            } else if ($record->deltatype === 'typed') {
                $typed += $growth;
            }
            $previous = (int)$record->charcount;
            $position++;
            $waspasted = $waspasted || $record->deltatype === 'pasted';
            if ($position % $step !== 0 && $position !== count($records)) {
                continue;
            }
            $snapshots[] = [
                'offset' => (int)$record->clientms - $start,
                'chars' => (int)$record->charcount,
                'delta' => $waspasted ? 'pasted' : (string)$record->deltatype,
                'wpm' => (int)$record->wpmestimate,
            ];
            $waspasted = false;
        }

        essay_replay_viewed::fire($context, [
            'relateduserid' => (int)$attempt->userid,
            'other' => ['attemptid' => (int)$attempt->id, 'slot' => (int)$params['slot']],
        ]);
        return ['snapshots' => $snapshots, 'typed' => $typed, 'pasted' => $pasted];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'snapshots' => new external_multiple_structure(new external_single_structure([
                'offset' => new external_value(PARAM_INT, 'Milliseconds since the first snapshot'),
                'chars' => new external_value(PARAM_INT, 'Character count'),
                'delta' => new external_value(PARAM_ALPHA, 'typed, pasted, deleted or idle'),
                'wpm' => new external_value(PARAM_INT, 'Words per minute estimate'),
            ])),
            'typed' => new external_value(PARAM_INT, 'Characters added by typing'),
            'pasted' => new external_value(PARAM_INT, 'Characters added by pasting'),
        ]);
    }
}
