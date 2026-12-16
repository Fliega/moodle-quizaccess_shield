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
 * Data generator for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Data generator for Shield settings, attempt records and telemetry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_shield_generator extends component_generator_base {
    /**
     * Enable Shield on a quiz.
     *
     * @param int $quizid
     * @param array $values settings (enabled, tier, honeypot, decoy, scramble, canvas)
     * @return stdClass settings record
     */
    public function enable_for_quiz(int $quizid, array $values = []): stdClass {
        global $DB;
        \quizaccess_shield\local\quiz_settings_store::save($quizid, array_merge(['enabled' => 1, 'tier' => 2], $values));
        return $DB->get_record('quizaccess_shield_settings', ['quizid' => $quizid], '*', MUST_EXIST);
    }

    /**
     * Behat entry point: settings for a quiz given as quizid plus setting values.
     *
     * @param array $data
     * @return stdClass
     */
    public function create_settings(array $data): stdClass {
        $quizid = (int)$data['quizid'];
        unset($data['quizid']);
        return $this->enable_for_quiz($quizid, $data);
    }

    /**
     * Add an event to an attempt.
     *
     * @param int $attemptid quiz attempt id
     * @param string $type
     * @param array $evidence
     * @param int $slot
     * @param int $clientms
     * @return int event id
     */
    public function create_event(int $attemptid, string $type, array $evidence = [], int $slot = 0, int $clientms = 0): int {
        global $DB;
        return (int)$DB->insert_record('quizaccess_shield_events', (object)[
            'attemptid' => $attemptid,
            'eventtype' => $type,
            'qtype' => null,
            'slot' => $slot ?: null,
            'weight' => 0,
            'evidence' => json_encode($evidence),
            'clientms' => $clientms,
            'timecreated' => time(),
        ]);
    }

    /**
     * Add an essay snapshot.
     *
     * @param int $attemptid
     * @param int $slot
     * @param int $chars
     * @param string $delta
     * @param int $clientms
     * @return int
     */
    public function create_snapshot(int $attemptid, int $slot, int $chars, string $delta, int $clientms): int {
        global $DB;
        return (int)$DB->insert_record('quizaccess_shield_snapshots', (object)[
            'attemptid' => $attemptid, 'slot' => $slot, 'charcount' => $chars, 'deltatype' => $delta,
            'wpmestimate' => 0, 'clientms' => $clientms, 'timecreated' => time(),
        ]);
    }
}
