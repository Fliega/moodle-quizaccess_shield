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
 * Proctor hint storage and rendering.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Keeps one hint per finding and attempt, and renders hints in the viewer's language.
 *
 * Hints are stored as a code plus parameters rather than as text: the request that creates them runs as the
 * student, so text would come out in the student's language.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hint_engine {
    /**
     * Bring stored hints in line with the findings of an attempt.
     *
     * @param int $attemptid quiz attempt id
     * @param array $findings from risk_scorer::compute()
     * @param int $now
     * @return int number of hints created or changed
     */
    public static function sync(int $attemptid, array $findings, int $now): int {
        global $DB;
        $existing = [];
        foreach ($DB->get_records('quizaccess_shield_hints', ['attemptid' => $attemptid]) as $hint) {
            $existing[$hint->hintcode] = $hint;
        }
        $changed = 0;
        foreach ($findings as $code => $finding) {
            $record = (object)[
                'attemptid' => $attemptid,
                'hintcode' => $code,
                'severity' => signals::severity($code),
                'params' => json_encode($finding['params']),
                'slots' => \core_text::substr(implode(',', $finding['slots']), 0, 255),
                'weight' => (int)$finding['weight'],
                'timemodified' => $now,
            ];
            if (isset($existing[$code])) {
                $old = $existing[$code];
                unset($existing[$code]);
                if (
                    $old->params === $record->params && (string)$old->slots === $record->slots
                        && (int)$old->weight === $record->weight && $old->severity === $record->severity
                ) {
                    continue;
                }
                $record->id = $old->id;
                $DB->update_record('quizaccess_shield_hints', $record);
            } else {
                $record->timecreated = $now;
                $DB->insert_record('quizaccess_shield_hints', $record);
            }
            $changed++;
        }
        if ($existing) {
            // Findings can disappear when an admin changes weights or thresholds.
            $DB->delete_records_list('quizaccess_shield_hints', 'id', array_column($existing, 'id'));
        }
        return $changed;
    }

    /**
     * Render a stored hint.
     *
     * @param \stdClass $hint record of quizaccess_shield_hints
     * @param \stdClass|null $cm course module of the quiz, to leave out the name of a student the current user may not see
     * @return array ['code', 'severity', 'title', 'summary', 'slots', 'weight', 'timemodified']
     */
    public static function render(\stdClass $hint, ?\stdClass $cm = null): array {
        $params = json_decode((string)$hint->params, true) ?: [];
        $a = (object)[
            'count' => (int)($params['count'] ?? 1),
            'slots' => $hint->slots !== null && $hint->slots !== '' ? str_replace(',', ', ', $hint->slots) : '-',
            'origin' => (string)($params['origin'] ?? ''),
            'name' => (string)($params['name'] ?? ''),
            'synthetic' => (int)($params['synthetic'] ?? 0),
            'slot' => (int)($params['slot'] ?? 0),
            'copychars' => (int)($params['copychars'] ?? 0),
            'away' => self::duration((int)round((float)($params['away'] ?? 0))),
            'delay' => format_float((float)($params['delay'] ?? 0), 1) . ' s',
            'chars' => (int)($params['chars'] ?? 0),
            'wpm' => (int)($params['wpm'] ?? 0),
            'gap' => self::duration((int)($params['gap'] ?? 0)),
            'words' => (int)($params['words'] ?? 0),
            'dwell' => format_float((float)($params['dwell'] ?? 0), 1) . ' s',
            'zeropointer' => (int)($params['zeropointer'] ?? 0),
            'shared' => (int)($params['shared'] ?? 0),
            'delta' => self::duration((int)($params['delta'] ?? 0)),
            'partner' => '-',
        ];
        if ($hint->hintcode === 'copy_blur_paste_cycle') {
            $a->action = ($params['kind'] ?? '') === 'paste'
                ? get_string('cycleaction_paste', 'quizaccess_shield', $a->chars)
                : get_string('cycleaction_answer', 'quizaccess_shield');
        }
        if ($hint->hintcode === 'peer_collusion' && !empty($params['partner'])) {
            $partnerid = (int)$params['partner'];
            if (!$cm || group_access::can_see($cm, $partnerid)) {
                $a->partner = self::partner_name($partnerid);
            }
        }
        $code = $hint->hintcode;
        $sm = get_string_manager();
        if (!$sm->string_exists('hint_' . $code, 'quizaccess_shield')) {
            $code = 'unknown';
        }
        return [
            'code' => $hint->hintcode,
            'severity' => $hint->severity,
            'title' => get_string('hint_' . $code . '_title', 'quizaccess_shield'),
            'summary' => get_string('hint_' . $code, 'quizaccess_shield', $a),
            'slots' => (string)$hint->slots,
            'weight' => (int)$hint->weight,
            'timemodified' => (int)$hint->timemodified,
        ];
    }

    /**
     * Length of time for use inside a sentence. format_time() turns zero seconds into "now".
     *
     * @param int $seconds
     * @return string
     */
    private static function duration(int $seconds): string {
        return $seconds ? format_time($seconds) : '0 ' . get_string('secs');
    }

    /**
     * Full name of a collusion partner.
     *
     * @param int $userid
     * @return string
     */
    private static function partner_name(int $userid): string {
        $user = \core_user::get_user($userid);
        return $user ? fullname($user) : get_string('unknownuser', 'quizaccess_shield');
    }

    /**
     * Severity order for sorting (critical first).
     *
     * @param string $severity
     * @return int
     */
    public static function severity_rank(string $severity): int {
        return ['critical' => 0, 'warning' => 1, 'info' => 2][$severity] ?? 3;
    }
}
