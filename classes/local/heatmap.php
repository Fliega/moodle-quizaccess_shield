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
 * Question compromise heatmap.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Per-question anomaly rates over the whole cohort of a quiz.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class heatmap {
    /** Share of attempts from which a slot is marked high. */
    public const HIGH = 0.3;
    /** Share of attempts from which a slot is marked medium. */
    public const MEDIUM = 0.1;
    /** Max answer-timing rows read for the fast-answer column. */
    public const MAX_TIMING_ROWS = 50000;

    /**
     * Build heatmap rows.
     *
     * @param int $quizid
     * @param \stdClass $cm course module of the quiz
     * @return array ['total' => int, 'slots' => array[]]
     */
    public static function build(int $quizid, \stdClass $cm): array {
        global $DB;
        [$groupsql, $groupparams] = group_access::sql($cm, 'sa.userid');
        $base = "FROM {quizaccess_shield_events} e
                 JOIN {quizaccess_shield_attempts} sa ON sa.attemptid = e.attemptid
                 JOIN {quiz_attempts} qa ON qa.id = sa.attemptid AND qa.preview = 0
                 JOIN {quiz_slots} qs ON qs.quizid = sa.quizid AND qs.slot = e.slot
                WHERE sa.quizid = :quizid AND e.slot IS NOT NULL AND $groupsql";
        $total = $DB->count_records_sql(
            "SELECT COUNT(1)
                                           FROM {quizaccess_shield_attempts} sa
                                           JOIN {quiz_attempts} qa ON qa.id = sa.attemptid AND qa.preview = 0
                                          WHERE sa.quizid = :quizid AND $groupsql",
            ['quizid' => $quizid] + $groupparams
        );
        $slots = [];
        $columns = ['copy' => 'copies', 'paste' => 'pastes', 'untrusted_input' => 'synthetic',
            'decoy_option_selected' => 'decoys'];
        [$insql, $params] = $DB->get_in_or_equal(array_keys($columns), SQL_PARAMS_NAMED);
        $params += ['quizid' => $quizid] + $groupparams;
        $rs = $DB->get_recordset_sql("SELECT e.slot, e.eventtype, COUNT(DISTINCT e.attemptid) AS attempts
                                      $base AND e.eventtype $insql
                                   GROUP BY e.slot, e.eventtype", $params);
        $flagged = [];
        $fast = [];
        foreach ($rs as $row) {
            $slot = (int)$row->slot;
            $slots[$slot] = $slots[$slot] ?? self::empty_row($slot);
            $slots[$slot][$columns[$row->eventtype]] = (int)$row->attempts;
        }
        $rs->close();

        // Distinct attempts per slot with any anomaly, for the rate.
        $rs = $DB->get_recordset_sql("SELECT DISTINCT e.slot, e.attemptid
                                      $base AND e.eventtype $insql", $params);
        foreach ($rs as $row) {
            $flagged[(int)$row->slot][(int)$row->attemptid] = true;
        }
        $rs->close();

        $rs = $DB->get_recordset_sql(
            "SELECT e.id, e.slot, e.attemptid, e.evidence $base AND e.eventtype = :timing",
            ['quizid' => $quizid, 'timing' => 'answer_timing'] + $groupparams,
            0,
            self::MAX_TIMING_ROWS
        );
        foreach ($rs as $row) {
            $ev = json_decode((string)$row->evidence, true) ?: [];
            if (
                (int)($ev['words'] ?? 0) >= risk_scorer::FAST_MIN_WORDS && (int)($ev['dwell'] ?? PHP_INT_MAX)
                    < risk_scorer::FAST_MAX_DWELL
            ) {
                $slot = (int)$row->slot;
                $slots[$slot] = $slots[$slot] ?? self::empty_row($slot);
                $fast[$slot][(int)$row->attemptid] = true;
                $slots[$slot]['fast'] = count($fast[$slot]);
                $flagged[$slot][(int)$row->attemptid] = true;
            }
        }
        $rs->close();

        ksort($slots);
        foreach ($slots as $slot => &$row) {
            $share = $total ? count($flagged[$slot] ?? []) / $total : 0;
            $row['rate'] = (int)round($share * 100);
            $row['level'] = $share >= self::HIGH ? 'high' : ($share >= self::MEDIUM ? 'medium' : 'low');
            $row['levellabel'] = get_string('level_' . $row['level'], 'quizaccess_shield');
        }
        unset($row);
        return ['total' => $total, 'slots' => array_values($slots)];
    }

    /**
     * Empty row for a slot.
     *
     * @param int $slot
     * @return array
     */
    private static function empty_row(int $slot): array {
        return ['slot' => $slot, 'copies' => 0, 'pastes' => 0, 'fast' => 0, 'synthetic' => 0, 'decoys' => 0];
    }
}
