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
 * Library callbacks for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the Shield overview to the course navigation for teachers.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 * @return void
 */
function quizaccess_shield_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context) {
    if (!\quizaccess_shield\local\config::enabled() || !has_capability('quizaccess/shield:viewreports', $context)) {
        return;
    }
    $navigation->add(
        get_string('courseindex', 'quizaccess_shield'),
        new moodle_url('/mod/quiz/accessrule/shield/index.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'quizaccess_shield',
        new pix_icon('i/report', '')
    );
}
