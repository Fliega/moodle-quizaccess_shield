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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Behat data generator: "Given the following "quizaccess_shield > settings" exist:".
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
