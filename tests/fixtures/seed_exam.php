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
 * Creates the exam of the test plan on a test site.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options, $unrecognised] = cli_get_params(
    ['help' => false, 'password' => '', 'students' => 200, 'questions' => 40, 'attempts' => 200],
    ['h' => 'help']
);
if ($options['help'] || $unrecognised || $options['password'] === '') {
    cli_writeln('Creates a course with quizzes, groups, students and open attempts for the test plan.');
    cli_writeln('Options: --password=<for all new users> [--students=200] [--questions=40] [--attempts=200]');
    exit($options['help'] ? 0 : 1);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script is for test sites only. Set debugging to DEVELOPER first.');
}

// The sample questions of Moodle need the developer packages (composer install).
$autoload = file_exists($CFG->dirroot . '/vendor/autoload.php') ? $CFG->dirroot : dirname($CFG->dirroot);
if (!file_exists($autoload . '/vendor/autoload.php')) {
    cli_error('Run "composer install" in the folder of Moodle first.');
}
require_once($autoload . '/vendor/autoload.php');

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$questiongenerator = $generator->get_plugin_generator('core_question');
$run = userdate(time(), '%y%m%d%H%M%S');
$course = $generator->create_course(['fullname' => 'Exam hall "Spring" & co ' . $run, 'shortname' => 'EXAM' . $run]);

$people = ['teacher' => 'editingteacher', 'tutor' => 'teacher', 'nogroup' => 'teacher'];
foreach ($people as $name => $role) {
    $people[$name] = $generator->create_user([
        'username' => $name . $run, 'firstname' => ucfirst($name), 'lastname' => 'Exam', 'password' => $options['password'],
    ]);
    $generator->enrol_user($people[$name]->id, $course->id, $role);
}
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $i === 2 ? 'Lab "B" & co' : 'Lab ' . $i]);
}
$generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $people['tutor']->id]);

$firstnames = ['Anna', 'Søren', 'Οδυσσέας', 'Мария', '王', 'Aïcha', 'Zoë', 'Jürgen'];
$lastnames = ["O'Brien", 'Şahin', 'Nguyễn', 'Müller-Lüdenscheidt', 'al-Khatib', 'Петрова'];
$students = [];
for ($i = 1; $i <= (int) $options['students']; $i++) {
    $student = $generator->create_user([
        'username' => 's' . $i . 'x' . $run, 'firstname' => $firstnames[$i % 8], 'lastname' => $lastnames[$i % 6] . ' ' . $i,
        'password' => $options['password'],
    ]);
    $generator->enrol_user($student->id, $course->id, 'student');
    $generator->create_group_member(['groupid' => $groups[$i % 6]->id, 'userid' => $student->id]);
    $students[] = $student;
}

$quizzes = [
    'Midterm: cells & membranes' => [(int) $options['questions'], ['timelimit' => 3600], ['tier' => 1]],
    'Active proctor test' => [6, ['timelimit' => 1200], ['tier' => 2]],
    'High security test' => [6, ['timelimit' => 1200], ['tier' => 3, 'scramble' => 1, 'canvas' => 1]],
];
$kinds = [
    ['multichoice', 'one_of_four'], ['truefalse', null], ['shortanswer', 'frogtoad'], ['numerical', 'pi'],
    ['multichoice', 'two_of_four'], ['match', 'foursubq'], ['essay', 'plain'],
];
$first = null;
foreach ($quizzes as $name => [$count, $settings, $shield]) {
    $quiz = $generator->create_module('quiz', $settings + [
        'course' => $course->id, 'name' => $name, 'questionsperpage' => 2, 'grade' => 10, 'attempts' => 0,
        'groupmode' => SEPARATEGROUPS,
    ]);
    $context = context_module::instance($quiz->cmid);
    $category = $questiongenerator->create_question_category(['contextid' => $context->id, 'name' => $name]);
    for ($i = 0; $i < $count; $i++) {
        [$qtype, $which] = $kinds[$i % 7];
        $text = '<p>Question ' . ($i + 1) . ': what follows for diffusion when p &lt; 0.05?</p>';
        $question = $questiongenerator->create_question($qtype, $which, [
            'category' => $category->id, 'questiontext' => ['text' => $text, 'format' => FORMAT_HTML],
        ]);
        quiz_add_quiz_question($question->id, $quiz);
    }
    \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    \quizaccess_shield\local\quiz_settings_store::save((int) $quiz->id, ['enabled' => 1] + $shield);
    cli_writeln($name . ': /mod/quiz/view.php?id=' . $quiz->cmid);
    $first = $first ?? $quiz;
}

$started = 0;
foreach (array_slice($students, 0, (int) $options['attempts']) as $student) {
    \core\session\manager::set_user($student);
    $quizobj = \mod_quiz\quiz_settings::create($first->id, $student->id);
    $usage = question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
    $usage->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
    $now = time();
    $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $student->id);
    $attempt = quiz_start_new_attempt($quizobj, $usage, $attempt, 1, $now);
    quiz_attempt_save_started($quizobj, $usage, $attempt);
    $started++;
}
cli_writeln('Course ' . $course->shortname . ', ' . count($students) . ' students, ' . $started
    . ' open attempts in the first quiz.');
cli_writeln('Users: teacher' . $run . ', tutor' . $run . ' (Lab 1 only), nogroup' . $run . ', s1x' . $run . ' and so on.');
