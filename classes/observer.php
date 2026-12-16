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
 * Event observers.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\quiz_settings_store;
use quizaccess_shield\local\risk_scorer;

/**
 * Reacts to quiz attempt events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Final rescore when an attempt is submitted (the last telemetry batch may have arrived just before).
     *
     * @param \mod_quiz\event\attempt_submitted $event
     * @return void
     */
    public static function attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        $row = attempt_manager::get((int)$event->objectid);
        if (!$row) {
            return;
        }
        $settings = quiz_settings_store::get($row->quizid);
        risk_scorer::rescore($row, $settings ? (int)$settings->tier : 1);
    }

    /**
     * Remove Shield data of a deleted attempt.
     *
     * @param \mod_quiz\event\attempt_deleted $event
     * @return void
     */
    public static function attempt_deleted(\mod_quiz\event\attempt_deleted $event): void {
        attempt_manager::delete_attempts([(int)$event->objectid]);
    }
}
