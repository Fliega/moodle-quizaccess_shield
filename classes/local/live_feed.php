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
 * Data for the live proctor console.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Builds the state of running attempts for the live console.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class live_feed {
    /** Max attempts returned per request. */
    public const MAX_ATTEMPTS = 400;
    /** Max hints returned per request. */
    public const MAX_HINTS = 1500;
    /** Attempts finished within this many seconds are still shown. */
    public const RECENT_FINISHED = 600;

    /**
     * Current state.
     *
     * @param \stdClass $quiz quiz record (id)
     * @param int $since only hints changed after this time (0 for all)
     * @param \stdClass $cm course module of the quiz
     * @return array
     */
    public static function build(\stdClass $quiz, int $since, \stdClass $cm): array {
        global $DB;
        $now = time();
        $settings = quiz_settings_store::get((int)$quiz->id);
        $tier = $settings ? (int)$settings->tier : 1;
        $gapthreshold = config::int('heartbeatgap');
        [$groupsql, $groupparams] = group_access::sql($cm, 'sa.userid');

        $sql = "SELECT sa.id, sa.attemptid, sa.userid, sa.riskscore, sa.status, sa.lastheartbeat, sa.bypass,
                       sa.timemodified, qa.state, qa.timefinish
                  FROM {quizaccess_shield_attempts} sa
                  JOIN {quiz_attempts} qa ON qa.id = sa.attemptid
                 WHERE sa.quizid = :quizid AND qa.preview = 0 AND $groupsql
                       AND (qa.state = :inprogress OR qa.state = :overdue OR qa.timefinish > :recent)
              ORDER BY sa.riskscore DESC, sa.id ASC";
        $rows = $DB->get_records_sql($sql, ['quizid' => $quiz->id, 'inprogress' => 'inprogress', 'overdue' => 'overdue',
            'recent' => $now - self::RECENT_FINISHED] + $groupparams, 0, self::MAX_ATTEMPTS);

        $attempts = [];
        $hints = [];
        if ($rows) {
            $attemptids = array_map(static fn($r) => (int)$r->attemptid, $rows);
            $userids = array_unique(array_map(static fn($r) => (int)$r->userid, $rows));
            $users = $DB->get_records_list(
                'user',
                'id',
                $userids,
                '',
                'id, ' . implode(', ', \core_user\fields::get_name_fields())
            );

            [$insql, $params] = $DB->get_in_or_equal($attemptids, SQL_PARAMS_NAMED);
            $answered = $DB->get_records_sql_menu("SELECT attemptid, COUNT(DISTINCT slot)
                                                     FROM {quizaccess_shield_events}
                                                    WHERE eventtype = 'answer' AND attemptid $insql
                                                 GROUP BY attemptid", $params);
            $total = $DB->count_records('quiz_slots', ['quizid' => $quiz->id]);

            // A finding can be replaced by a more exact one. The console drops what is not in this list any more.
            $codes = [];
            $fields = 'id, attemptid, hintcode';
            foreach ($DB->get_records_select('quizaccess_shield_hints', "attemptid $insql", $params, 'id', $fields) as $hint) {
                $codes[(int)$hint->attemptid][] = (string)$hint->hintcode;
            }

            foreach ($rows as $row) {
                $user = $users[$row->userid] ?? null;
                $stale = $tier >= 2 && $row->state === 'inprogress' && (int)$row->lastheartbeat > 0
                    && $now - (int)$row->lastheartbeat > $gapthreshold;
                $attempts[] = [
                    'attemptid' => (int)$row->attemptid,
                    'userid' => (int)$row->userid,
                    'fullname' => $user ? fullname($user) : '-',
                    'status' => (string)$row->status,
                    'score' => (int)$row->riskscore,
                    // An overdue attempt is not submitted yet either.
                    'inprogress' => in_array($row->state, ['inprogress', 'overdue'], true),
                    'stale' => $stale,
                    'bypass' => (bool)$row->bypass,
                    'answered' => (int)($answered[$row->attemptid] ?? 0),
                    'total' => $total,
                    'codes' => $codes[(int)$row->attemptid] ?? [],
                    'lastseen' => (int)max($row->lastheartbeat, $row->timemodified),
                ];
            }

            $params['since'] = $since;
            $records = $DB->get_records_select(
                'quizaccess_shield_hints',
                "attemptid $insql AND timemodified > :since",
                $params,
                'timemodified DESC',
                '*',
                0,
                self::MAX_HINTS
            );
            foreach ($records as $record) {
                $rendered = hint_engine::render($record, $cm);
                $rendered['attemptid'] = (int)$record->attemptid;
                $hints[] = $rendered;
            }
        }
        return ['attempts' => $attempts, 'hints' => $hints, 'servertime' => $now];
    }
}
