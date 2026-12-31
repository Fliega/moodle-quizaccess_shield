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
 * Shared helpers for quizaccess_shield tests.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Creates a course, a quiz with Shield and started attempts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait test_helper {
    /**
     * Course, quiz with one true/false question, Shield enabled.
     *
     * @param array $shield Shield settings
     * @return array [course, quiz, cm, context]
     */
    protected function create_shield_quiz(array $shield = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'questionsperpage' => 1]);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $generator->get_plugin_generator('quizaccess_shield')->enable_for_quiz((int)$quiz->id, $shield);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id);
        return [$course, $quiz, $cm, \context_module::instance($cm->id)];
    }

    /**
     * Enrol a student and start an attempt.
     *
     * @param \stdClass $course
     * @param \stdClass $quiz
     * @param \stdClass|null $user
     * @param int $number number of the attempt
     * @return array [user, attempt]
     */
    protected function start_attempt(\stdClass $course, \stdClass $quiz, ?\stdClass $user = null, int $number = 1): array {
        $generator = $this->getDataGenerator();
        $user = $user ?? $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $user->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $timenow = time();
        $attempt = quiz_create_attempt($quizobj, $number, false, $timenow, false, $user->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, $number, $timenow);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return [$user, $attempt];
    }

    /**
     * Submit an attempt.
     *
     * @param int $attemptid
     * @param int $time
     * @return void
     */
    protected function finish_attempt(int $attemptid, int $time): void {
        $attempt = \mod_quiz\quiz_attempt::create($attemptid);
        // Moodle 5.0 split finishing into submit and grade; 4.5 has process_finish().
        if (method_exists($attempt, 'process_submit')) {
            $attempt->process_submit($time, false);
            $attempt->process_grade_submission($time);
        } else {
            $attempt->process_finish($time, false);
        }
    }
}
