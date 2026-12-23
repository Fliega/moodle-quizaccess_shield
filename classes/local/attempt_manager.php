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
 * Shield attempt records and client configuration.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Creates the Shield record of a quiz attempt and builds the configuration the browser receives.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_manager {
    /** Integer fields of an attempt record. */
    private const INT_FIELDS = ['id', 'quizid', 'attemptid', 'userid', 'riskscore', 'heartbeatcount', 'heartbeatgaps',
        'lastheartbeat', 'bypass', 'eventcount', 'snapshotcount', 'timecreated', 'timemodified'];

    /**
     * Get or create the Shield record of an attempt.
     *
     * @param int $quizid
     * @param int $attemptid
     * @param int $userid
     * @return \stdClass
     */
    public static function ensure(int $quizid, int $attemptid, int $userid): \stdClass {
        global $DB;
        $row = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $attemptid]);
        if ($row) {
            return self::cast($row);
        }
        $now = time();
        $row = (object)[
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'userid' => $userid,
            'riskscore' => 0,
            'status' => risk_scorer::STATUS_CLEAN,
            'heartbeatcount' => 0,
            'heartbeatgaps' => 0,
            'lastheartbeat' => 0,
            'hbkey' => bin2hex(random_bytes(32)),
            'hbnonce' => bin2hex(random_bytes(16)),
            'canaryseed' => watermark::new_seed(),
            'bypass' => 0,
            'eventcount' => 0,
            'snapshotcount' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        try {
            $row->id = $DB->insert_record('quizaccess_shield_attempts', $row);
        } catch (\dml_write_exception $e) {
            // Two tabs opened the attempt at the same time; the unique key let the other one win.
            $row = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $attemptid], '*', MUST_EXIST);
        }
        return self::cast($row);
    }

    /**
     * Load the Shield record of an attempt.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function get(int $attemptid): ?\stdClass {
        global $DB;
        $row = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $attemptid]);
        return $row ? self::cast($row) : null;
    }

    /**
     * Cast integer fields of a record loaded from the database.
     *
     * @param \stdClass $row
     * @return \stdClass
     */
    public static function cast(\stdClass $row): \stdClass {
        foreach (self::INT_FIELDS as $field) {
            if (isset($row->$field)) {
                $row->$field = (int)$row->$field;
            }
        }
        return $row;
    }

    /**
     * Issue a fresh heartbeat nonce.
     *
     * @param \stdClass $row
     * @return string
     */
    public static function rotate_nonce(\stdClass $row): string {
        global $DB;
        $row->hbnonce = bin2hex(random_bytes(16));
        $DB->set_field('quizaccess_shield_attempts', 'hbnonce', $row->hbnonce, ['id' => $row->id]);
        return $row->hbnonce;
    }

    /**
     * Configuration handed to quizaccess_shield/main. Kept small: js_call_amd() arguments stay under 1024 characters.
     *
     * @param \stdClass $row Shield attempt record
     * @param \stdClass $settings quiz settings record
     * @param int $cmid
     * @param bool $bypass user has quizaccess/shield:bypassobfuscation
     * @param bool $antiscrape apply DOM changes on this page
     * @return array
     */
    public static function client_config(\stdClass $row, \stdClass $settings, int $cmid, bool $bypass, bool $antiscrape): array {
        $tier = (int)$settings->tier;
        $config = [
            'a' => (int)$row->attemptid,
            'cm' => $cmid,
            't' => $tier,
            'iv' => max(10, min(120, config::int('heartbeatinterval'))),
            'hb' => $tier >= 2 ? 1 : 0,
            'n' => $tier >= 2 ? self::rotate_nonce($row) : '',
            'k' => $tier >= 2 ? $row->hbkey : '',
            'q' => config::monitored_qtypes(),
            'x' => config::excluded_qtypes(),
            'by' => $bypass ? 1 : 0,
            'f' => [],
        ];
        if ($antiscrape && !$bypass) {
            $config['s'] = $row->canaryseed;
            $config['m'] = watermark::marker($row->canaryseed);
            if (config::bool('canary')) {
                $config['b'] = watermark::signed_bits((int)$row->userid, (int)$row->attemptid, $row->canaryseed);
            }
            $config['f'] = [
                'hg' => config::bool('homoglyphs') ? 1 : 0,
                'hp' => (int)$settings->honeypot,
                'dc' => (int)$settings->decoy,
                'sc' => (int)$settings->scramble,
                'cv' => ($tier >= 3 && $settings->canvas) ? 1 : 0,
                'al' => config::bool('classalias') ? 1 : 0,
            ];
        } else if (!$bypass) {
            $config['m'] = watermark::marker($row->canaryseed);
        }
        // Stay well under the js_call_amd() limit; the browser has its own default exclusion list.
        if (strlen(json_encode($config)) > 950) {
            unset($config['x']);
        }
        return $config;
    }

    /**
     * Number of attempts of a quiz the current user may see, by status. Teacher previews do not count.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @return int[] ['attempts' => int, 'review' => int, 'flagged' => int]
     */
    public static function counts(\stdClass|\cm_info $cm): array {
        global $DB;
        [$groupsql, $params] = group_access::sql($cm, 'sa.userid');
        $menu = $DB->get_records_sql_menu("SELECT sa.status, COUNT(1)
                                             FROM {quizaccess_shield_attempts} sa
                                             JOIN {quiz_attempts} qa ON qa.id = sa.attemptid AND qa.preview = 0
                                            WHERE sa.quizid = :quizid AND $groupsql
                                         GROUP BY sa.status", $params + ['quizid' => $cm->instance]);
        return [
            'attempts' => (int)array_sum($menu),
            'review' => (int)($menu[risk_scorer::STATUS_REVIEW] ?? 0),
            'flagged' => (int)($menu[risk_scorer::STATUS_FLAGGED] ?? 0),
        ];
    }

    /**
     * Delete all Shield data of some quiz attempts.
     *
     * @param int[] $attemptids
     * @return void
     */
    public static function delete_attempts(array $attemptids): void {
        global $DB;
        foreach (array_chunk(array_values($attemptids), 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            foreach (['events', 'hints', 'snapshots', 'attempts'] as $table) {
                $DB->delete_records_select('quizaccess_shield_' . $table, "attemptid $insql", $params);
            }
        }
    }
}
