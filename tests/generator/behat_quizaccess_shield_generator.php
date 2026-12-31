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
 * Behat data generator for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Behat data generator: "Given the following "quizaccess_shield > settings" exist:".
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quizaccess_shield_generator extends behat_generator_base {
    /**
     * Entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'settings' => [
                'singular' => 'setting',
                'datagenerator' => 'settings',
                'required' => ['quiz'],
                'switchids' => ['quiz' => 'quizid'],
            ],
            'events' => [
                'singular' => 'event',
                'datagenerator' => 'event',
                'required' => ['quiz', 'user', 'type'],
                'switchids' => ['quiz' => 'quizid', 'user' => 'userid'],
            ],
            'snapshots' => [
                'singular' => 'snapshot',
                'datagenerator' => 'snapshot',
                'required' => ['quiz', 'user', 'slot', 'chars', 'delta', 'second'],
                'switchids' => ['quiz' => 'quizid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Quiz id from its name.
     *
     * @param string $name
     * @return int
     */
    protected function get_quiz_id(string $name): int {
        global $DB;
        return (int)$DB->get_field('quiz', 'id', ['name' => $name], MUST_EXIST);
    }

    /**
     * Create settings.
     *
     * @param array $data
     * @return void
     */
    protected function process_settings(array $data): void {
        $quizid = (int)$data['quizid'];
        unset($data['quizid']);
        $this->componentdatagenerator->enable_for_quiz($quizid, $data);
    }

    /**
     * Create an event in the newest attempt of a person.
     *
     * @param array $data
     * @return void
     */
    protected function process_event(array $data): void {
        $attemptid = $this->monitored_attempt($data);
        $evidence = json_decode($data['evidence'] ?? '{}', true);
        $this->componentdatagenerator->create_event($attemptid, $data['type'], $evidence, (int)($data['slot'] ?? 0));
        $row = \quizaccess_shield\local\attempt_manager::get($attemptid);
        $settings = \quizaccess_shield\local\quiz_settings_store::get((int)$data['quizid']);
        \quizaccess_shield\local\risk_scorer::rescore($row, (int)$settings->tier);
    }

    /**
     * Create a point of the timeline of an essay in the newest attempt of a person.
     *
     * @param array $data
     * @return void
     */
    protected function process_snapshot(array $data): void {
        $attemptid = $this->monitored_attempt($data);
        $clientms = 1000 * (int)$data['second'];
        $chars = (int)$data['chars'];
        $this->componentdatagenerator->create_snapshot($attemptid, (int)$data['slot'], $chars, $data['delta'], $clientms);
    }

    /**
     * The newest attempt of a person, monitored as if its page had been opened.
     *
     * @param array $data quizid and userid
     * @return int
     */
    private function monitored_attempt(array $data): int {
        global $DB;
        $params = ['quiz' => $data['quizid'], 'userid' => $data['userid']];
        $attemptid = (int)$DB->get_field('quiz_attempts', 'MAX(id)', $params, MUST_EXIST);
        \quizaccess_shield\local\attempt_manager::ensure((int)$data['quizid'], $attemptid, (int)$data['userid']);
        return $attemptid;
    }
}
