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
 * Weighted scoring and sequence correlation.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

use quizaccess_shield\event\attempt_status_changed;

/**
 * Turns raw telemetry into findings, a score and a status.
 *
 * compute() is a pure function over event records so that it can be tested without a database;
 * rescore() loads the events of one attempt, stores the result and keeps the hints in sync.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class risk_scorer {
    /** Status values. */
    public const STATUS_CLEAN = 'clean';
    /** Status values. */
    public const STATUS_REVIEW = 'review';
    /** Status values. */
    public const STATUS_FLAGGED = 'flagged';

    /** A blur must follow the copy within this many milliseconds to count as a lookup. */
    public const CYCLE_COPY_TO_BLUR = 30000;
    /** Shortest time away that counts as a lookup (shorter is usually an accidental alt-tab). */
    public const CYCLE_MIN_AWAY = 4000;
    /** Longest time away that still counts as one lookup. */
    public const CYCLE_MAX_AWAY = 180000;
    /** Paste or answer must follow the return within this many milliseconds. */
    public const CYCLE_RETURN_TO_ACTION = 15000;
    /** Questions of at least this many words count for the reading-speed check. */
    public const FAST_MIN_WORDS = 50;
    /** Answer time below which a long question counts as "not read". */
    public const FAST_MAX_DWELL = 1500;
    /** Number of fast long questions needed for a finding. */
    public const FAST_MIN_COUNT = 3;
    /** Pointer anomalies per counted finding. */
    public const POINTER_PER_FINDING = 3;
    /** Minimum burst size for the transcription check. */
    public const BURST_MIN_CHARS = 150;
    /** Paste size from which a paste without prior typing is a bulk paste. */
    public const BULK_PASTE_CHARS = 60;

    /**
     * Compute findings, score and status from events.
     *
     * @param \stdClass[] $events records with eventtype, slot, evidence (JSON string or array), clientms, id
     * @param int $tier quiz tier
     * @return array ['findings' => array, 'score' => int, 'status' => string]
     */
    public static function compute(array $events, int $tier = 1): array {
        $events = array_values($events);
        usort($events, static function ($a, $b): int {
            return [(int)$a->clientms, (int)($a->id ?? 0)] <=> [(int)$b->clientms, (int)($b->id ?? 0)];
        });

        $findings = [];
        $add = static function (string $code, ?int $slot, array $params = []) use (&$findings): void {
            if (!isset($findings[$code])) {
                $findings[$code] = ['count' => 0, 'slots' => [], 'params' => $params];
            }
            $findings[$code]['count']++;
            if ($slot) {
                $findings[$code]['slots'][$slot] = $slot;
            }
        };

        $wpmthreshold = config::int('wpmthreshold');
        $copy = null;
        $blur = null;
        $focus = null;
        $copies = [];
        $consumed = [];
        $blurs = [];
        $fast = [];
        $pointer = 0;
        $maxgap = 0;
        $pastechars = 0;

        $cycle = static function (
            \stdClass $action,
            string $kind,
            int $chars
        ) use (
            &$copy,
            &$blur,
            &$focus,
            &$consumed,
            &$findings,
            $add
): void {
            $copyev = self::evidence($copy);
            $add('copy_blur_paste_cycle', $copy->slot ? (int)$copy->slot : null, [
                'slot' => (int)$copy->slot,
                'copychars' => (int)($copyev['chars'] ?? 0),
                'away' => round(((int)$focus->clientms - (int)$blur->clientms) / 1000, 1),
                'kind' => $kind,
                'chars' => $chars,
                'delay' => round(((int)$action->clientms - (int)$focus->clientms) / 1000, 1),
            ]);
            $consumed['copy' . spl_object_id($copy)] = true;
            $consumed['blur' . spl_object_id($blur)] = true;
            $copy = $blur = $focus = null;
        };

        foreach ($events as $e) {
            $ev = self::evidence($e);
            $slot = !empty($e->slot) ? (int)$e->slot : null;
            $ms = (int)$e->clientms;
            switch ($e->eventtype) {
                case 'shadow_dom_ext':
                case 'shadow_dom_unlisted':
                    $add($e->eventtype, $slot, ['origin' => (string)($ev['origin'] ?? '')]);
                    break;
                case 'war_probe_hit':
                    $add('war_probe_hit', null, ['name' => (string)($ev['name'] ?? '')]);
                    break;
                case 'webdriver':
                case 'decoy_option_selected':
                case 'untrusted_input':
                case 'injected_ui':
                    $add($e->eventtype, $slot);
                    break;
                case 'devtools':
                    $add('devtools_suspected', null);
                    break;
                case 'heartbeat_gap':
                    $maxgap = max($maxgap, (int)($ev['gap'] ?? 0));
                    $add('heartbeat_gap', null);
                    break;
                case 'peer_collusion':
                    $add('peer_collusion', null, [
                        'partner' => (int)($ev['partneruserid'] ?? 0),
                        'shared' => (int)($ev['shared'] ?? 0),
                        'delta' => (int)($ev['delta'] ?? 0),
                    ]);
                    break;
                case 'copy':
                    if (!empty($ev['honeypot'])) {
                        $add('honeypot_copied', $slot);
                    }
                    $copies[] = $e;
                    $copy = $e;
                    $blur = $focus = null;
                    break;
                case 'tab_blur':
                    $blurs[] = $e;
                    if ($copy && !$blur && $ms - (int)$copy->clientms <= self::CYCLE_COPY_TO_BLUR) {
                        $blur = $e;
                    }
                    break;
                case 'tab_focus':
                    if ($blur && !$focus) {
                        $away = $ms - (int)$blur->clientms;
                        if ($away >= self::CYCLE_MIN_AWAY && $away <= self::CYCLE_MAX_AWAY) {
                            $focus = $e;
                        } else {
                            $copy = $blur = null;
                        }
                    }
                    break;
                case 'paste':
                    $chars = (int)($ev['chars'] ?? 0);
                    $echo = !empty($ev['zw']) || !empty($ev['homoglyph']) || !empty($ev['marker']);
                    if ($echo) {
                        $add('prompt_echo_paste', $slot);
                        $findings['prompt_echo_paste']['params']['chars'] =
                            max($chars, (int)($findings['prompt_echo_paste']['params']['chars'] ?? 0));
                    } else if ($chars > self::BULK_PASTE_CHARS && (int)($ev['typed'] ?? 0) === 0) {
                        $add('bulk_paste', $slot);
                        $pastechars += $chars;
                        $findings['bulk_paste']['params']['chars'] = $pastechars;
                    }
                    if ($focus && $ms - (int)$focus->clientms <= self::CYCLE_RETURN_TO_ACTION) {
                        $cycle($e, 'paste', $chars);
                    }
                    break;
                case 'answer':
                    if ($focus && $ms - (int)$focus->clientms <= self::CYCLE_RETURN_TO_ACTION) {
                        $cycle($e, 'answer', 0);
                    }
                    break;
                case 'answer_timing':
                    $words = (int)($ev['words'] ?? 0);
                    $dwell = (int)($ev['dwell'] ?? PHP_INT_MAX);
                    if ($words >= self::FAST_MIN_WORDS && $dwell < self::FAST_MAX_DWELL) {
                        $fast[] = ['slot' => $slot, 'words' => $words, 'dwell' => $dwell, 'moves' => (int)($ev['moves'] ?? 0)];
                    }
                    break;
                case 'typing_burst':
                    $chars = (int)($ev['chars'] ?? 0);
                    $wpm = (int)($ev['wpm'] ?? 0);
                    $backspace = (int)($ev['backspace'] ?? 0);
                    $cv = (float)($ev['ikicv'] ?? 1);
                    $sentencepauses = (int)($ev['sentencepauses'] ?? 0);
                    if (
                        $chars >= self::BURST_MIN_CHARS && $wpm > $wpmthreshold && $backspace < $chars * 0.01
                            && $cv < 0.35 && $sentencepauses === 0
                    ) {
                        $add('transcription_typing', $slot, ['wpm' => $wpm, 'chars' => $chars]);
                    }
                    break;
                case 'pointer_anomaly':
                    $pointer++;
                    break;
            }
        }

        foreach ($copies as $c) {
            $ev = self::evidence($c);
            if (empty($consumed['copy' . spl_object_id($c)]) && empty($ev['honeypot']) && !empty($ev['intext'])) {
                $add('question_copy', $c->slot ? (int)$c->slot : null);
            }
        }
        foreach ($blurs as $b) {
            if (empty($consumed['blur' . spl_object_id($b)])) {
                $add('tab_blur', null);
            }
        }
        if (count($fast) >= self::FAST_MIN_COUNT) {
            $add('superhuman_speed', null, [
                'count' => count($fast),
                'words' => (int)round(array_sum(array_column($fast, 'words')) / count($fast)),
                'dwell' => round(array_sum(array_column($fast, 'dwell')) / count($fast) / 1000, 1),
                'zeropointer' => count(array_filter($fast, static fn($f) => $f['moves'] === 0)),
            ]);
            foreach ($fast as $f) {
                if ($f['slot']) {
                    $findings['superhuman_speed']['slots'][$f['slot']] = $f['slot'];
                }
            }
        }
        for ($i = 0; $i < intdiv($pointer, self::POINTER_PER_FINDING); $i++) {
            $add('pointer_linear', null, ['count' => $pointer]);
        }
        if (isset($findings['heartbeat_gap'])) {
            $findings['heartbeat_gap']['params']['gap'] = $maxgap;
        }
        if (isset($findings['shadow_dom_ext'])) {
            $findings['shadow_dom_ext']['params']['synthetic'] = $findings['untrusted_input']['count'] ?? 0;
        }

        $score = 0;
        $noncontext = false;
        foreach ($findings as $code => &$finding) {
            $finding['weight'] = signals::weight($code) * min($finding['count'], signals::max($code));
            $finding['params']['count'] = $finding['params']['count'] ?? $finding['count'];
            ksort($finding['slots']);
            $score += $finding['weight'];
            if (!signals::is_context($code) && $finding['weight'] > 0) {
                $noncontext = true;
            }
        }
        unset($finding);

        $status = self::STATUS_CLEAN;
        if ($noncontext) {
            if ($score >= config::int('flagthreshold')) {
                $status = self::STATUS_FLAGGED;
            } else if ($score >= config::int('reviewthreshold')) {
                $status = self::STATUS_REVIEW;
            }
        }
        // Tier 3 treats any heartbeat interruption as worth a look, whatever the score.
        if ($tier >= 3 && isset($findings['heartbeat_gap']) && $status === self::STATUS_CLEAN) {
            $status = self::STATUS_REVIEW;
        }

        return ['findings' => $findings, 'score' => $score, 'status' => $status];
    }

    /**
     * Decoded evidence of an event record.
     *
     * @param \stdClass $event
     * @return array
     */
    public static function evidence(\stdClass $event): array {
        if (is_array($event->evidence ?? null)) {
            return $event->evidence;
        }
        $decoded = json_decode((string)($event->evidence ?? ''), true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Recompute and store the score, status and hints of one attempt.
     *
     * @param \stdClass $shieldattempt row of quizaccess_shield_attempts
     * @param int $tier quiz tier
     * @return array result of compute()
     */
    public static function rescore(\stdClass $shieldattempt, int $tier): array {
        global $DB;
        $events = $DB->get_records(
            'quizaccess_shield_events',
            ['attemptid' => $shieldattempt->attemptid],
            'clientms ASC, id ASC',
            'id, eventtype, slot, evidence, clientms',
            0,
            config::int('maxevents') + 100
        );
        $result = self::compute($events, $tier);
        $now = time();
        $oldstatus = (string)$shieldattempt->status;

        $DB->update_record('quizaccess_shield_attempts', (object)[
            'id' => $shieldattempt->id,
            'riskscore' => $result['score'],
            'status' => $result['status'],
            'timemodified' => $now,
        ]);
        hint_engine::sync((int)$shieldattempt->attemptid, $result['findings'], $now);

        if ($oldstatus !== $result['status']) {
            $shieldattempt->status = $result['status'];
            $shieldattempt->riskscore = $result['score'];
            attempt_status_changed::fire_for($shieldattempt, $oldstatus);
            if ($result['status'] === self::STATUS_FLAGGED && $tier >= 2 && config::bool('notifyflagged')) {
                notifier::queue((int)$shieldattempt->attemptid);
            }
        }
        return $result;
    }
}
