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
 * External function quizaccess_shield_record_events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\config;
use quizaccess_shield\local\recorder;

/**
 * Stores a batch of client telemetry and processes the heartbeat.
 *
 * The response never says anything about scores or findings, so a student cannot probe the detection.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_events extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'heartbeat' => new external_value(PARAM_BOOL, 'Whether this request carries a heartbeat', VALUE_DEFAULT, false),
            'nonce' => new external_value(PARAM_ALPHANUM, 'Nonce issued by the server', VALUE_DEFAULT, ''),
            'signature' => new external_value(PARAM_ALPHANUM, 'Hex HMAC of attemptid:nonce:seq', VALUE_DEFAULT, ''),
            'seq' => new external_value(PARAM_INT, 'Heartbeat sequence number', VALUE_DEFAULT, 0),
            'events' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Event type'),
                'slot' => new external_value(PARAM_INT, 'Question slot or 0', VALUE_DEFAULT, 0),
                'qtype' => new external_value(PARAM_ALPHANUMEXT, 'Question type or empty', VALUE_DEFAULT, ''),
                'data' => new external_value(PARAM_RAW, 'JSON evidence (timings and counts only)', VALUE_DEFAULT, ''),
                'time' => new external_value(PARAM_INT, 'Client time in milliseconds', VALUE_DEFAULT, 0),
            ]), 'Events', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Record events.
     *
     * @param int $attemptid
     * @param bool $heartbeat
     * @param string $nonce
     * @param string $signature
     * @param int $seq
     * @param array $events
     * @return array
     */
    public static function execute(
        int $attemptid,
        bool $heartbeat = false,
        string $nonce = '',
        string $signature = '',
        int $seq = 0,
        array $events = []
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid, 'heartbeat' => $heartbeat, 'nonce' => $nonce, 'signature' => $signature,
            'seq' => $seq, 'events' => $events,
        ]);
        self::keep_login();
        [$attempt, , , $settings] = attempt_access::own_attempt((int)$params['attemptid']);
        $interval = max(10, min(120, config::int('heartbeatinterval')));
        if (!$settings || $attempt->state !== 'inprogress') {
            // Nothing to record; answer like a normal request.
            return ['nonce' => '', 'interval' => $interval];
        }
        $row = attempt_manager::ensure((int)$attempt->quiz, (int)$attempt->id, (int)$attempt->userid);
        $hb = $params['heartbeat'] ? ['nonce' => $params['nonce'], 'signature' => $params['signature'], 'seq' => $params['seq']]
            : null;
        $result = recorder::process($row, $settings, $params['events'], $hb);
        return ['nonce' => $result['nonce'], 'interval' => $interval];
    }

    /**
     * Keeps the login of somebody who works in an attempt, as every request to Moodle does.
     *
     * The page asks without a session update. Only then is an ended login an error there and does not replace the attempt.
     * A login that has ended is not brought back.
     */
    private static function keep_login(): void {
        global $CFG;
        if (!defined('NO_SESSION_UPDATE') || !NO_SESSION_UPDATE) {
            return;
        }
        $left = \core\session\manager::time_remaining(session_id())['timeremaining'];
        // Moodle writes this time every 20 seconds at most, too.
        if ($left > 0 && $left < $CFG->sessiontimeout - 20) {
            \core\session\manager::touch_session(session_id());
        }
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'nonce' => new external_value(PARAM_ALPHANUM, 'Nonce for the next heartbeat, empty when none'),
            'interval' => new external_value(PARAM_INT, 'Seconds until the next flush'),
        ]);
    }
}
