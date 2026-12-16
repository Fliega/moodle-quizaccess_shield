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
 * External functions for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_shield_record_events' => [
        'classname' => \quizaccess_shield\external\record_events::class,
        'description' => 'Stores a batch of client telemetry and processes the attempt heartbeat.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_shield_get_signatures' => [
        'classname' => \quizaccess_shield\external\get_signatures::class,
        'description' => 'Returns the extension probe list and DOM selectors for a running attempt.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_shield_get_live_hints' => [
        'classname' => \quizaccess_shield\external\get_live_hints::class,
        'description' => 'Returns running attempts and new proctor hints for the live console.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'quizaccess/shield:liveproctor',
    ],
    'quizaccess_shield_get_essay_replay' => [
        'classname' => \quizaccess_shield\external\get_essay_replay::class,
        'description' => 'Returns the essay construction timeline of one question in an attempt.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'quizaccess/shield:viewreports',
    ],
];
