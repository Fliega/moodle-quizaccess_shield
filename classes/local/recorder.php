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
 * Telemetry intake: validation, classification, heartbeat.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Validates and stores a batch of client telemetry for one attempt.
 *
 * Weights are always assigned here, never taken from the client.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recorder {
    /** Max events accepted per request. */
    public const MAX_BATCH = 60;
    /** Max size of one evidence payload in bytes. */
    public const MAX_EVIDENCE = 2000;
    /** Max keys kept per evidence payload. */
    public const MAX_KEYS = 16;

    /** Largest number kept in an evidence payload. */
    public const MAX_NUMBER = 1000000000;
    /** Latest client time kept, in milliseconds (year 2286). */
    private const MAX_CLIENTMS = 9999999999999;

    /** Event types that do not need a rescore on their own. */
    private const QUIET_TYPES = ['answer', 'answer_timing', 'tab_focus', 'heartbeat_invalid'];

    /**
     * Process a heartbeat and a batch of events.
     *
     * @param \stdClass $row Shield attempt record (cast)
     * @param \stdClass $settings quiz settings
     * @param array $events list of ['type', 'slot', 'qtype', 'data', 'time']
     * @param array|null $heartbeat ['nonce', 'signature', 'seq'] or null
     * @return array ['nonce' => string, 'stored' => int]
     */
    public static function process(\stdClass $row, \stdClass $settings, array $events, ?array $heartbeat): array {
        global $DB;
        $now = time();
        $records = [];
        $snapshots = [];
        $nonce = '';
        $hbrecords = [];

        if ($heartbeat !== null && (int)$settings->tier >= 2) {
            [$nonce, $hbrecords] = self::heartbeat(
                $row,
                (string)$heartbeat['nonce'],
                (string)$heartbeat['signature'],
                (int)$heartbeat['seq'],
                $now
            );
        }

        $room = max(0, config::int('maxevents') - $row->eventcount);
        foreach ($hbrecords as $record) {
            // Gaps are always kept. They need a valid heartbeat, so they cannot be used to fill the table.
            if ($record->eventtype !== 'heartbeat_invalid' || $room > 0) {
                $records[] = $record;
            }
        }
        // The browser can send any number. A question that is not in the quiz would show up in the heatmap.
        $lastslot = $events ? $DB->count_records('quiz_slots', ['quizid' => $row->quizid]) : 0;
        $known = self::already_stored((int)$row->attemptid, $events);
        $snaproom = max(0, config::int('maxsnapshots') - $row->snapshotcount);
        foreach (array_slice($events, 0, self::MAX_BATCH) as $event) {
            $type = (string)($event['type'] ?? '');
            if (!in_array($type, signals::CLIENT_TYPES, true)) {
                continue;
            }
            $evidence = self::clean_evidence((string)($event['data'] ?? ''));
            $slot = max(0, (int)($event['slot'] ?? 0));
            $slot = $slot > $lastslot ? 0 : $slot;
            $clientms = max(0, min(self::MAX_CLIENTMS, (int)($event['time'] ?? 0)));
            if ($type === 'essay_snapshot') {
                if (isset($known["$type|$slot|$clientms"])) {
                    continue;
                }
                if (count($snapshots) < $snaproom && $slot > 0) {
                    $snapshots[] = (object)[
                        'attemptid' => $row->attemptid,
                        'slot' => $slot,
                        'charcount' => max(0, (int)($evidence['chars'] ?? 0)),
                        'deltatype' => in_array($evidence['delta'] ?? '', ['typed', 'pasted', 'deleted', 'idle'], true)
                            ? $evidence['delta'] : 'idle',
                        'wpmestimate' => max(0, min(1000, (int)($evidence['wpm'] ?? 0))),
                        'clientms' => $clientms,
                        'timecreated' => $now,
                    ];
                }
                continue;
            }
            $classified = self::classify($type, $evidence);
            if ($classified === null || count($records) >= $room) {
                continue;
            }
            [$storedtype, $weight, $evidence] = $classified;
            if (isset($known["$storedtype|$slot|$clientms"])) {
                continue;
            }
            $qtype = clean_param((string)($event['qtype'] ?? ''), PARAM_ALPHANUMEXT);
            $records[] = (object)[
                'attemptid' => $row->attemptid,
                'eventtype' => $storedtype,
                'qtype' => $qtype !== '' ? \core_text::substr($qtype, 0, 50) : null,
                'slot' => $slot ?: null,
                'weight' => $weight,
                'evidence' => $evidence ? json_encode($evidence) : null,
                'clientms' => $clientms,
                'timecreated' => $now,
            ];
        }

        if ($records) {
            $DB->insert_records('quizaccess_shield_events', $records);
        }
        if ($snapshots) {
            $DB->insert_records('quizaccess_shield_snapshots', $snapshots);
        }
        // Increment in SQL: a page-hide beacon and a regular flush can arrive together.
        $DB->execute('UPDATE {quizaccess_shield_attempts}
                         SET eventcount = eventcount + ?, snapshotcount = snapshotcount + ?, timemodified = ?
                       WHERE id = ?', [count($records), count($snapshots), $now, $row->id]);
        $row->eventcount += count($records);
        $row->snapshotcount += count($snapshots);

        $needsrescore = false;
        foreach ($records as $record) {
            if (!in_array($record->eventtype, self::QUIET_TYPES, true)) {
                $needsrescore = true;
                break;
            }
        }
        if ($needsrescore) {
            risk_scorer::rescore($row, (int)$settings->tier);
        }
        return ['nonce' => $nonce, 'stored' => count($records)];
    }

    /**
     * Events of this batch that arrived before.
     *
     * The page sends a batch again when it got no answer. The server may have stored it all the same, only too late for the
     * page, and the student would then have left the page or copied the question twice.
     *
     * @param int $attemptid
     * @param array $events batch as sent by the page
     * @return bool[] by "type|slot|client time"
     */
    private static function already_stored(int $attemptid, array $events): array {
        global $DB;
        $times = [];
        foreach (array_slice($events, 0, self::MAX_BATCH) as $event) {
            $time = min(self::MAX_CLIENTMS, (int)($event['time'] ?? 0));
            if ($time > 0) {
                $times[$time] = $time;
            }
        }
        if (!$times) {
            return [];
        }
        $known = [];
        [$insql, $params] = $DB->get_in_or_equal(array_values($times), SQL_PARAMS_NAMED);
        $params['attemptid'] = $attemptid;
        $select = "attemptid = :attemptid AND clientms $insql";
        $fields = 'id, eventtype, slot, clientms';
        foreach ($DB->get_records_select('quizaccess_shield_events', $select, $params, '', $fields) as $old) {
            $known[$old->eventtype . '|' . (int)$old->slot . '|' . $old->clientms] = true;
        }
        foreach ($DB->get_records_select('quizaccess_shield_snapshots', $select, $params, '', 'id, slot, clientms') as $old) {
            $known['essay_snapshot|' . (int)$old->slot . '|' . $old->clientms] = true;
        }
        return $known;
    }

    /**
     * Verify a heartbeat and advance the nonce chain.
     *
     * The key lives in the page, so the signature does not prove much on its own; the server-issued nonce
     * chain is what stops replayed or forged heartbeats from hiding a pause.
     *
     * @param \stdClass $row
     * @param string $nonce
     * @param string $signature hex HMAC-SHA256 of "attemptid:nonce:seq", or '' when the browser has no SubtleCrypto
     * @param int $seq
     * @param int $now
     * @return array [string next nonce, \stdClass[] event records]
     */
    public static function heartbeat(\stdClass $row, string $nonce, string $signature, int $seq, int $now): array {
        global $DB;
        $records = [];
        $valid = $nonce !== '' && hash_equals((string)$row->hbnonce, $nonce);
        // Browsers can sign on every https site. Without https they cannot, and the nonce has to do.
        if ($valid && ($signature !== '' || is_https())) {
            $expected = hash_hmac('sha256', $row->attemptid . ':' . $nonce . ':' . $seq, (string)$row->hbkey);
            $valid = hash_equals($expected, strtolower($signature));
        }
        $update = (object)['id' => $row->id, 'hbnonce' => bin2hex(random_bytes(16))];
        if (!$valid) {
            $records[] = (object)[
                'attemptid' => $row->attemptid, 'eventtype' => 'heartbeat_invalid', 'qtype' => null, 'slot' => null,
                'weight' => 0, 'evidence' => json_encode(['seq' => $seq]), 'clientms' => 0, 'timecreated' => $now,
            ];
        } else {
            $gap = $row->lastheartbeat > 0 ? $now - $row->lastheartbeat : 0;
            if ($gap > config::int('heartbeatgap')) {
                $records[] = (object)[
                    'attemptid' => $row->attemptid, 'eventtype' => 'heartbeat_gap', 'qtype' => null, 'slot' => null,
                    'weight' => signals::weight('heartbeat_gap'), 'evidence' => json_encode(['gap' => $gap]),
                    'clientms' => (int)$now * 1000, 'timecreated' => $now,
                ];
                $update->heartbeatgaps = $row->heartbeatgaps + 1;
            }
            $update->heartbeatcount = $row->heartbeatcount + 1;
            $update->lastheartbeat = $now;
        }
        $DB->update_record('quizaccess_shield_attempts', $update);
        foreach ((array)$update as $field => $value) {
            $row->$field = $value;
        }
        return [$update->hbnonce, $records];
    }

    /**
     * Decode client evidence and keep only short scalar values.
     *
     * @param string $json
     * @return array
     */
    public static function clean_evidence(string $json): array {
        if ($json === '' || strlen($json) > self::MAX_EVIDENCE) {
            return [];
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $clean = [];
        foreach ($data as $key => $value) {
            if (count($clean) >= self::MAX_KEYS || !is_string($key) || !preg_match('/^[a-z0-9_]{1,24}$/', $key)) {
                continue;
            }
            if (is_bool($value)) {
                $clean[$key] = $value;
            } else if (is_int($value) || is_float($value)) {
                // Infinite numbers cannot be stored as JSON.
                $value = max(-self::MAX_NUMBER, min(self::MAX_NUMBER, $value));
                $clean[$key] = is_float($value) ? round($value, 3) : $value;
            } else if (is_string($value)) {
                $clean[$key] = \core_text::substr(clean_param($value, PARAM_TEXT), 0, 128);
            }
        }
        return $clean;
    }

    /**
     * Decide what to store for a client event.
     *
     * @param string $type client type
     * @param array $evidence cleaned evidence
     * @return array|null [stored type, weight, evidence] or null to drop
     */
    public static function classify(string $type, array $evidence): ?array {
        switch ($type) {
            case 'shadow_dom':
                $id = strtolower((string)($evidence['id'] ?? ''));
                if ($id === '' || in_array($id, config::extension_allowlist(), true)) {
                    return null;
                }
                $evidence['origin'] = ($evidence['scheme'] ?? 'extension') . '://' . $id;
                $known = signature_registry::find($id);
                if ($known) {
                    $evidence['name'] = $known['name'];
                    return ['shadow_dom_ext', signals::weight('shadow_dom_ext'), $evidence];
                }
                return ['shadow_dom_unlisted', signals::weight('shadow_dom_unlisted'), $evidence];
            case 'war_probe_hit':
                $known = signature_registry::find((string)($evidence['id'] ?? ''));
                if (!$known) {
                    return null;
                }
                return ['war_probe_hit', signals::weight('war_probe_hit'), ['id' => $known['id'], 'name' => $known['name']]];
            case 'webdriver':
            case 'decoy_option_selected':
            case 'untrusted_input':
            case 'injected_ui':
                return [$type, signals::weight($type), $evidence];
            case 'devtools':
                return [$type, signals::weight('devtools_suspected'), $evidence];
            case 'copy':
                $weight = !empty($evidence['honeypot']) ? signals::weight('honeypot_copied')
                    : (!empty($evidence['intext']) ? signals::weight('question_copy') : 0);
                return [$type, $weight, $evidence];
            case 'paste':
                $echo = !empty($evidence['zw']) || !empty($evidence['homoglyph']) || !empty($evidence['marker']);
                $bulk = (int)($evidence['chars'] ?? 0) > risk_scorer::BULK_PASTE_CHARS && (int)($evidence['typed'] ?? 0) === 0;
                $weight = $echo ? signals::weight('prompt_echo_paste') : ($bulk ? signals::weight('bulk_paste') : 0);
                return [$type, $weight, $evidence];
            case 'tab_blur':
                return [$type, signals::weight('tab_blur'), $evidence];
            default:
                return [$type, 0, $evidence];
        }
    }
}
