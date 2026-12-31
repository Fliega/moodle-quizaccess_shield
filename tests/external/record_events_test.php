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
 * Tests for the record_events web service.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\external;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once(__DIR__ . '/../test_helper.php');

/**
 * Tests for quizaccess_shield_record_events, called the way the AJAX service calls it.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\external\record_events
 * @covers     \quizaccess_shield\local\recorder
 * @covers     \quizaccess_shield\local\heatmap
 */
final class record_events_test extends \externallib_advanced_testcase {
    use \quizaccess_shield\test_helper;

    /**
     * Partial input (no heartbeat fields) stores events with server-side weights.
     */
    public function test_partial_input(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();

        $response = external_api::call_external_function('quizaccess_shield_record_events', [
            'attemptid' => $attempt->id,
            'events' => [
                ['type' => 'untrusted_input', 'slot' => 1, 'data' => json_encode(['weight' => 0, 'event' => 'click'])],
                ['type' => 'copy', 'data' => json_encode(['chars' => 30, 'intext' => true])],
                ['type' => 'not_a_type'],
                ['type' => 'essay_snapshot', 'slot' => 1, 'data' => json_encode(['chars' => 12, 'delta' => 'typed'])],
            ],
        ]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame('', $response['data']['nonce']);
        $events = $DB->get_records('quizaccess_shield_events', ['attemptid' => $attempt->id], 'id');
        $this->assertCount(2, $events);
        $first = reset($events);
        $this->assertSame('untrusted_input', $first->eventtype);
        $this->assertEquals(55, $first->weight);
        $this->assertSame(1, $DB->count_records('quizaccess_shield_snapshots', ['attemptid' => $attempt->id]));
        $row = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $attempt->id]);
        $this->assertEquals(2, $row->eventcount);
        $this->assertEquals(70, $row->riskscore);
        $this->assertSame('review', $row->status);
    }

    /**
     * Heartbeats advance the nonce chain; a wrong nonce or signature is recorded, a gap is detected.
     */
    public function test_heartbeat_chain(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $sig = hash_hmac('sha256', $attempt->id . ':' . $row->hbnonce . ':1', $row->hbkey);

        $response = external_api::call_external_function('quizaccess_shield_record_events', [
            'attemptid' => $attempt->id, 'heartbeat' => true, 'nonce' => $row->hbnonce, 'signature' => $sig, 'seq' => 1,
        ]);
        $this->assertFalse($response['error'], json_encode($response));
        $next = $response['data']['nonce'];
        $this->assertNotSame($row->hbnonce, $next);
        $this->assertEquals(1, $DB->get_field('quizaccess_shield_attempts', 'heartbeatcount', ['id' => $row->id]));

        // Pretend the last heartbeat was two minutes ago.
        $DB->set_field('quizaccess_shield_attempts', 'lastheartbeat', time() - 120, ['id' => $row->id]);
        $sig = hash_hmac('sha256', $attempt->id . ':' . $next . ':2', $row->hbkey);
        external_api::call_external_function('quizaccess_shield_record_events', [
            'attemptid' => $attempt->id, 'heartbeat' => true, 'nonce' => $next, 'signature' => $sig, 'seq' => 2,
        ]);
        $this->assertTrue($DB->record_exists('quizaccess_shield_events', ['attemptid' => $attempt->id,
            'eventtype' => 'heartbeat_gap']));

        // Replaying an old nonce is recorded as invalid.
        external_api::call_external_function('quizaccess_shield_record_events', [
            'attemptid' => $attempt->id, 'heartbeat' => true, 'nonce' => $next, 'seq' => 3,
        ]);
        $this->assertTrue($DB->record_exists('quizaccess_shield_events', ['attemptid' => $attempt->id,
            'eventtype' => 'heartbeat_invalid']));
    }

    /**
     * A heartbeat without a signature is invalid on https, where every browser can sign, and accepted on plain http.
     */
    public function test_heartbeat_without_signature(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $invalid = ['attemptid' => $attempt->id, 'eventtype' => 'heartbeat_invalid'];

        $CFG->wwwroot = 'https://www.example.com/moodle';
        \quizaccess_shield\local\recorder::heartbeat($row, $row->hbnonce, '', 1, time());
        $this->assertEquals(0, $row->heartbeatcount);
        $settings = (object)['tier' => 2];
        \quizaccess_shield\local\recorder::process(
            $row,
            $settings,
            [],
            ['nonce' => $row->hbnonce, 'signature' => '', 'seq' => 2]
        );
        $this->assertSame(1, $DB->count_records('quizaccess_shield_events', $invalid));

        $CFG->wwwroot = 'http://www.example.com/moodle';
        \quizaccess_shield\local\recorder::process(
            $row,
            $settings,
            [],
            ['nonce' => $row->hbnonce, 'signature' => '', 'seq' => 3]
        );
        $this->assertSame(1, $DB->count_records('quizaccess_shield_events', $invalid));
        $this->assertEquals(1, $row->heartbeatcount);
    }

    /**
     * Invalid heartbeats stop at the event limit of an attempt.
     */
    public function test_invalid_heartbeats_are_limited(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('maxevents', 2, 'quizaccess_shield');
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        for ($seq = 1; $seq <= 5; $seq++) {
            \quizaccess_shield\local\recorder::process(
                $row,
                (object)['tier' => 2],
                [],
                ['nonce' => 'wrong', 'signature' => '', 'seq' => $seq]
            );
        }
        $this->assertSame(2, $DB->count_records('quizaccess_shield_events', ['attemptid' => $attempt->id]));
    }

    /**
     * Another user's attempt is refused.
     */
    public function test_not_own_attempt(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz();
        [, $attempt] = $this->start_attempt($course, $quiz);
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        $this->setUser($other);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('quizaccess_shield_record_events', ['attemptid' => $attempt->id]);
        $this->assertTrue($response['error']);
    }

    /**
     * Unknown extensions are classified as unlisted, allow-listed ones are dropped.
     */
    public function test_extension_classification(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('extallowlist', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'quizaccess_shield');
        set_config('signatures', json_encode(['extensions' => [['name' => 'Solver', 'browser' => 'chromium',
            'id' => str_repeat('a', 32), 'probe' => 'icon.png']]]), 'quizaccess_shield');
        \quizaccess_shield\local\signature_registry::purge();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $events = [];
        foreach (['a', 'b', 'c'] as $letter) {
            $events[] = ['type' => 'shadow_dom',
                'data' => json_encode(['scheme' => 'chrome-extension', 'id' => str_repeat($letter, 32)])];
        }
        external_api::call_external_function(
            'quizaccess_shield_record_events',
            ['attemptid' => $attempt->id, 'events' => $events]
        );
        $types = $DB->get_fieldset_select('quizaccess_shield_events', 'eventtype', 'attemptid = ? ORDER BY id', [$attempt->id]);
        $this->assertSame(['shadow_dom_ext', 'shadow_dom_unlisted'], $types);
    }

    /**
     * Numbers a browser makes up neither stop the recording nor invent questions in the heatmap.
     */
    public function test_invented_numbers(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, $cm] = $this->create_shield_quiz(['tier' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('quizaccess_shield_record_events', [
            'attemptid' => $attempt->id,
            'events' => [
                ['type' => 'paste', 'slot' => 1, 'data' => '{"chars":1e999,"typed":0}', 'time' => PHP_INT_MAX],
                ['type' => 'paste', 'slot' => 999, 'data' => '{"chars":99999999999999}'],
                ['type' => 'essay_snapshot', 'slot' => 1, 'data' => '{"chars":99999999999999,"delta":"typed"}'],
                ['type' => 'essay_snapshot', 'slot' => PHP_INT_MAX, 'data' => '{"chars":5,"delta":"typed"}'],
            ],
        ]);
        $this->assertFalse($response['error'], json_encode($response));
        $events = array_values($DB->get_records('quizaccess_shield_events', ['attemptid' => $attempt->id], 'id'));
        $this->assertCount(2, $events);
        $this->assertEquals(\quizaccess_shield\local\recorder::MAX_NUMBER, json_decode($events[0]->evidence)->chars);
        $this->assertLessThan(10 ** 13, (int)$events[0]->clientms);
        $this->assertNull($events[1]->slot);
        $this->assertSame(1, $DB->count_records('quizaccess_shield_snapshots', ['attemptid' => $attempt->id]));

        // Rows written by earlier versions.
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_event((int)$attempt->id, 'paste', [], 999);
        for ($i = 0; $i < 3; $i++) {
            $generator->create_event((int)$attempt->id, 'answer_timing', ['words' => 80, 'dwell' => 400], 1);
        }
        $this->setAdminUser();
        $heatmap = \quizaccess_shield\local\heatmap::build((int)$quiz->id, $cm);
        $this->assertSame([1], array_column($heatmap['slots'], 'slot'));
        $this->assertSame(1, $heatmap['slots'][0]['fast']);
    }

    /**
     * A batch that the page sends again, because it got no answer in time, is counted once.
     */
    public function test_batch_sent_again(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $copy = ['type' => 'copy', 'slot' => 1, 'data' => '{"chars":80,"intext":true}', 'time' => 1790000000000];
        $blur = ['type' => 'tab_blur', 'time' => 1790000001000];
        $snapshot = ['type' => 'essay_snapshot', 'slot' => 1, 'data' => '{"chars":5,"delta":"typed"}', 'time' => 1790000002000];
        record_events::execute((int)$attempt->id, false, '', '', 0, [$copy, $blur, $snapshot]);
        $score = $DB->get_field('quizaccess_shield_attempts', 'riskscore', ['attemptid' => $attempt->id]);

        // The second time, one more event has joined the queue, and one happened in the same millisecond elsewhere.
        $later = ['time' => 1790000003000] + $copy;
        $elsewhere = ['type' => 'paste', 'data' => '{"chars":3,"typed":1}'] + $copy;
        record_events::execute((int)$attempt->id, false, '', '', 0, [$copy, $blur, $snapshot, $elsewhere]);
        $row = $DB->get_record('quizaccess_shield_attempts', ['attemptid' => $attempt->id]);
        $this->assertEquals(3, $row->eventcount);
        $this->assertEquals(1, $row->snapshotcount);
        $this->assertEquals($score, $row->riskscore);
        $this->assertSame(3, $DB->count_records('quizaccess_shield_events', ['attemptid' => $attempt->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_shield_snapshots', ['attemptid' => $attempt->id]));

        // Copying the question once more is a new event.
        record_events::execute((int)$attempt->id, false, '', '', 0, [$later]);
        $this->assertSame(2, $DB->count_records('quizaccess_shield_events', ['attemptid' => $attempt->id, 'eventtype' => 'copy']));
    }

    /**
     * Nothing is recorded any more once the attempt is submitted or Shield is switched off, and the page gets a normal answer.
     */
    public function test_nothing_to_record(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 2]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $events = [['type' => 'webdriver', 'time' => 5]];
        set_config('enabled', 0, 'quizaccess_shield');
        $this->assertSame('', record_events::execute((int)$attempt->id, true, 'x', '', 1, $events)['nonce']);
        set_config('enabled', 1, 'quizaccess_shield');
        $this->finish_attempt((int)$attempt->id, time());
        $this->assertSame('', record_events::execute((int)$attempt->id, true, 'x', '', 1, $events)['nonce']);
        $this->assertSame(0, $DB->count_records('quizaccess_shield_events'));
        $this->assertSame(0, $DB->count_records('quizaccess_shield_attempts'));
    }

    /**
     * A student cannot send findings that only the server makes, nor more events than allowed in one request.
     */
    public function test_forged_and_too_many_events(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_shield_quiz(['tier' => 1]);
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $this->setUser($user);
        $forged = [];
        foreach (\quizaccess_shield\local\signals::SERVER_TYPES as $type) {
            $forged[] = ['type' => $type, 'data' => '{"partneruserid":2,"gap":999}'];
        }
        // An extension that is not in the registry was not found by a probe.
        $forged[] = ['type' => 'war_probe_hit', 'data' => '{"id":"' . str_repeat('z', 32) . '","name":"Somebody else"}'];
        record_events::execute((int)$attempt->id, false, '', '', 0, $forged);
        $this->assertSame(0, $DB->count_records('quizaccess_shield_events'));

        $many = array_map(static fn(int $i): array => ['type' => 'answer', 'slot' => 1, 'time' => $i], range(1, 200));
        record_events::execute((int)$attempt->id, false, '', '', 0, $many);
        $this->assertSame(\quizaccess_shield\local\recorder::MAX_BATCH, $DB->count_records('quizaccess_shield_events'));
    }

    /**
     * Evidence that is not a flat list of short values is reduced to one, and never stops the request.
     *
     * @dataProvider evidence
     * @param string $json
     * @param array $expected
     */
    public function test_clean_evidence(string $json, array $expected): void {
        $this->assertSame($expected, \quizaccess_shield\local\recorder::clean_evidence($json));
    }

    /**
     * What a browser may send as evidence.
     *
     * @return array[]
     */
    public static function evidence(): array {
        return [
            'nothing' => ['', []],
            'no JSON' => ['{"chars":', []],
            'a number' => ['5', []],
            'a list' => ['[1,2]', []],
            'nested values' => ['{"chars":5,"more":{"a":1},"list":[1],"nothing":null}', ['chars' => 5]],
            'names with other signs' => ['{"Chars":5,"a b":1,"<b>":1,"ok_1":2}', ['ok_1' => 2]],
            'fractions and booleans' => ['{"cv":0.123456,"zw":true,"away":-3}', ['cv' => 0.123, 'zw' => true, 'away' => -3]],
            'long text' => ['{"id":"' . str_repeat('ü', 300) . '"}', ['id' => str_repeat('ü', 128)]],
            'too long' => ['{"id":"' . str_repeat('x', 2000) . '"}', []],
        ];
    }
}
