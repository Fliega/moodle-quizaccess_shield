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
 * Cohort analysis for synchronised answers.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Looks for pairs of finished attempts that share rare wrong answers and finished close together
 * or from the same network.
 *
 * Wrong answers that many students share (a popular distractor) say little, so only answers given by
 * at most RARE_SHARE of the cohort are counted.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class collusion_analyzer {
    /** Minimum shared rare wrong answers for a pair. */
    public const MIN_SHARED = 3;
    /** Minimum share of the smaller wrong-answer set. */
    public const MIN_RATIO = 0.6;
    /** Max difference of finish times in seconds. */
    public const MAX_FINISH_DELTA = 180;
    /** A wrong answer is rare when at most this share of attempts gave it. */
    public const RARE_SHARE = 0.1;

    /**
     * Analyse one quiz.
     *
     * @param int $quizid
     * @return array ['attempts' => int, 'pairs' => array[]]
     */
    public static function analyse(int $quizid): array {
        global $DB;
        self::forget_own_attempts($quizid);
        $limit = config::int('collusionmaxattempts');
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            "quiz = :quiz AND state = :state AND preview = 0 AND timefinish > 0",
            ['quiz' => $quizid, 'state' => 'finished'],
            'timefinish DESC',
            'id, uniqueid, userid, timefinish',
            0,
            $limit
        );
        if (count($attempts) < 2) {
            return ['attempts' => count($attempts), 'pairs' => []];
        }
        $byusage = [];
        foreach ($attempts as $attempt) {
            $byusage[(int)$attempt->uniqueid] = (int)$attempt->id;
        }

        // Wrong answers per attempt, and an index from (question, answer) to the attempts that gave it. A slot is not enough:
        // with random questions, two students can have different questions in the same place.
        $wrong = [];
        $index = [];
        foreach (array_chunk(array_keys($byusage), 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rs = $DB->get_recordset_select(
                'question_attempts',
                "questionusageid $insql",
                $params,
                '',
                'id, questionusageid, questionid, responsesummary, rightanswer'
            );
            foreach ($rs as $qa) {
                $response = trim((string)$qa->responsesummary);
                $right = trim((string)$qa->rightanswer);
                // An essay has no right answer, so nothing written there is a wrong one.
                if ($response === '' || $right === '' || $response === $right) {
                    continue;
                }
                $attemptid = $byusage[(int)$qa->questionusageid];
                $key = $qa->questionid . '|' . sha1(\core_text::strtolower($response));
                $wrong[$attemptid] = ($wrong[$attemptid] ?? 0) + 1;
                $index[$key][] = $attemptid;
            }
            $rs->close();
        }

        $maxsharers = max(2, (int)floor(count($attempts) * self::RARE_SHARE));
        $shared = [];
        foreach ($index as $ids) {
            $ids = array_values(array_unique($ids));
            $n = count($ids);
            if ($n < 2 || $n > $maxsharers) {
                continue;
            }
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $a = min($ids[$i], $ids[$j]);
                    $b = max($ids[$i], $ids[$j]);
                    // The same student in a second attempt makes the same mistakes again.
                    if ($attempts[$a]->userid === $attempts[$b]->userid) {
                        continue;
                    }
                    $shared[$a . ':' . $b] = ($shared[$a . ':' . $b] ?? 0) + 1;
                }
            }
        }

        $ips = self::submit_ips($attempts);
        $pairs = [];
        foreach ($shared as $key => $count) {
            [$a, $b] = array_map('intval', explode(':', $key));
            if ($count < self::MIN_SHARED || $count < self::MIN_RATIO * min($wrong[$a] ?? 0, $wrong[$b] ?? 0)) {
                continue;
            }
            $delta = abs((int)$attempts[$a]->timefinish - (int)$attempts[$b]->timefinish);
            $samesubnet = isset($ips[$a], $ips[$b]) && self::same_subnet($ips[$a], $ips[$b]);
            // A shared network is common in exam rooms, so on its own it needs more shared answers.
            if ($delta > self::MAX_FINISH_DELTA && !($samesubnet && $count >= self::MIN_SHARED + 2)) {
                continue;
            }
            $pairs[] = ['a' => $a, 'b' => $b, 'shared' => $count, 'delta' => $delta, 'subnet' => $samesubnet];
        }

        foreach ($pairs as $pair) {
            self::record($quizid, $attempts[$pair['a']], $attempts[$pair['b']], $pair);
            self::record($quizid, $attempts[$pair['b']], $attempts[$pair['a']], $pair);
        }
        return ['attempts' => count($attempts), 'pairs' => $pairs];
    }

    /**
     * Remove findings that name the student as the partner of the own attempt. Versions up to 3.1.1 stored them.
     *
     * @param int $quizid
     * @return void
     */
    public static function forget_own_attempts(int $quizid): void {
        global $DB;
        $events = $DB->get_records_sql("SELECT e.id, e.attemptid, e.evidence, sa.userid
                                          FROM {quizaccess_shield_attempts} sa
                                          JOIN {quizaccess_shield_events} e ON e.attemptid = sa.attemptid
                                         WHERE sa.quizid = ? AND e.eventtype = 'peer_collusion'", [$quizid]);
        $own = array_filter($events, static function ($event): bool {
            $evidence = json_decode((string)$event->evidence, true) ?: [];
            return (int)($evidence['partneruserid'] ?? 0) === (int)$event->userid;
        });
        if (!$own) {
            return;
        }
        $DB->delete_records_list('quizaccess_shield_events', 'id', array_keys($own));
        $settings = quiz_settings_store::get($quizid);
        foreach (array_unique(array_column($own, 'attemptid')) as $attemptid) {
            $row = attempt_manager::get((int)$attemptid);
            if ($row) {
                risk_scorer::rescore($row, $settings ? (int)$settings->tier : 1);
            }
        }
    }

    /**
     * Store a collusion event on one side of a pair and rescore it.
     *
     * @param int $quizid
     * @param \stdClass $attempt
     * @param \stdClass $partner
     * @param array $pair
     * @return void
     */
    private static function record(int $quizid, \stdClass $attempt, \stdClass $partner, array $pair): void {
        global $DB;
        $row = attempt_manager::ensure($quizid, (int)$attempt->id, (int)$attempt->userid);
        $existing = $DB->get_records(
            'quizaccess_shield_events',
            ['attemptid' => $row->attemptid, 'eventtype' => 'peer_collusion'],
            '',
            'id, evidence'
        );
        foreach ($existing as $event) {
            $ev = json_decode((string)$event->evidence, true) ?: [];
            if ((int)($ev['partnerattemptid'] ?? 0) === (int)$partner->id) {
                return;
            }
        }
        $now = time();
        $DB->insert_record('quizaccess_shield_events', (object)[
            'attemptid' => $row->attemptid,
            'eventtype' => 'peer_collusion',
            'qtype' => null,
            'slot' => null,
            'weight' => signals::weight('peer_collusion'),
            'evidence' => json_encode([
                'partnerattemptid' => (int)$partner->id,
                'partneruserid' => (int)$partner->userid,
                'shared' => $pair['shared'],
                'delta' => $pair['delta'],
                'subnet' => $pair['subnet'],
            ]),
            'clientms' => (int)$attempt->timefinish * 1000,
            'timecreated' => $now,
        ]);
        $settings = quiz_settings_store::get($quizid);
        risk_scorer::rescore($row, $settings ? (int)$settings->tier : 1);
    }

    /**
     * IP addresses of attempt submissions from the standard log, when that log is in use.
     *
     * @param \stdClass[] $attempts Attempts by id, with timefinish
     * @return array attemptid => ip
     */
    private static function submit_ips(array $attempts): array {
        global $DB;
        if (!$attempts || !$DB->get_manager()->table_exists('logstore_standard_log')) {
            return [];
        }
        // The log has an index on the time, not on the event. Without a time the database reads the whole log.
        $since = min(array_map('intval', array_column($attempts, 'timefinish'))) - HOURSECS;
        $ips = [];
        foreach (array_chunk(array_keys($attempts), 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $params['eventname'] = '\\mod_quiz\\event\\attempt_submitted';
            $params['since'] = $since;
            $rs = $DB->get_recordset_select(
                'logstore_standard_log',
                "timecreated >= :since AND eventname = :eventname AND objectid $insql",
                $params,
                '',
                'id, objectid, ip'
            );
            foreach ($rs as $log) {
                $ips[(int)$log->objectid] = (string)$log->ip;
            }
            $rs->close();
        }
        return $ips;
    }

    /**
     * Whether two IPv4 addresses share a /24 network.
     *
     * @param string $a
     * @param string $b
     * @return bool
     */
    public static function same_subnet(string $a, string $b): bool {
        if (!filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !filter_var($b, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        return implode('.', array_slice(explode('.', $a), 0, 3)) === implode('.', array_slice(explode('.', $b), 0, 3));
    }
}
