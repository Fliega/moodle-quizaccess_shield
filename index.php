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
 * Course overview of Shield quizzes.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');

use quizaccess_shield\event\course_index_viewed;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('quizaccess/shield:viewreports', $context);

$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/shield/index.php', ['id' => $course->id]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('courseindex', 'quizaccess_shield'));
$PAGE->set_heading(format_string($course->fullname));

$modinfo = get_fast_modinfo($course);
$quizzes = [];
$cms = $modinfo->get_instances_of('quiz');
if ($cms) {
    $quizids = array_map(static fn($cm) => (int)$cm->instance, $cms);
    [$insql, $params] = $DB->get_in_or_equal(array_values($quizids), SQL_PARAMS_NAMED);
    $settings = $DB->get_records_select('quizaccess_shield_settings', "quizid $insql AND enabled = 1", $params, '',
        'quizid, tier');
    $counts = $DB->get_records_sql("SELECT sa.quizid, COUNT(1) AS attempts,
                                           SUM(CASE WHEN sa.status = 'review' THEN 1 ELSE 0 END) AS review,
                                           SUM(CASE WHEN sa.status = 'flagged' THEN 1 ELSE 0 END) AS flagged
                                      FROM {quizaccess_shield_attempts} sa
                                      JOIN {quiz_attempts} qa ON qa.id = sa.attemptid AND qa.preview = 0
                                     WHERE sa.quizid $insql
                                  GROUP BY sa.quizid", $params);
    foreach ($cms as $cm) {
        if (!$cm->uservisible || !isset($settings[$cm->instance])) {
            continue;
        }
        $cmcontext = context_module::instance($cm->id);
        if (!has_capability('quizaccess/shield:viewreports', $cmcontext)) {
            continue;
        }
        $count = $counts[$cm->instance] ?? null;
        $quizzes[] = [
            'name' => $cm->get_formatted_name(),
            'tierlabel' => get_string('tier' . (int)$settings[$cm->instance]->tier, 'quizaccess_shield'),
            'attempts' => (int)($count->attempts ?? 0),
            'review' => (int)($count->review ?? 0),
            'flagged' => (int)($count->flagged ?? 0),
            'reporturl' => (new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cm->id]))->out(false),
            'liveurl' => (new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cm->id, 'mode' => 'live']))
                ->out(false),
            'canlive' => has_capability('quizaccess/shield:liveproctor', $cmcontext),
        ];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('courseindex', 'quizaccess_shield'));
echo $OUTPUT->render_from_template('quizaccess_shield/course_index', ['quizzes' => $quizzes, 'hasquizzes' => !empty($quizzes)]);
echo $OUTPUT->footer();

course_index_viewed::fire($context);
