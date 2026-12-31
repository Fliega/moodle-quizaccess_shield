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
 * Teacher report: overview, attempt detail, live console and heatmap.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');

use core_reportbuilder\system_report_factory;
use quizaccess_shield\event\live_console_viewed;
use quizaccess_shield\event\report_viewed;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\group_access;
use quizaccess_shield\local\heatmap;
use quizaccess_shield\local\hint_engine;
use quizaccess_shield\local\quiz_settings_store;
use quizaccess_shield\reportbuilder\local\systemreports\attempts;

$cmid = required_param('id', PARAM_INT);
$mode = optional_param('mode', 'overview', PARAM_ALPHA);
$attemptid = optional_param('attempt', 0, PARAM_INT);

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], 'id, name', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);

$modes = ['overview', 'attempt', 'live', 'heatmap'];
if (!in_array($mode, $modes, true)) {
    $mode = 'overview';
}
require_capability($mode === 'live' ? 'quizaccess/shield:liveproctor' : 'quizaccess/shield:viewreports', $context);

$url = new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cmid, 'mode' => $mode]);
if ($attemptid) {
    $url->param('attempt', $attemptid);
}
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('reporttitle', 'quizaccess_shield', format_string($quiz->name)));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$settings = quiz_settings_store::get((int)$quiz->id);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reporttitle', 'quizaccess_shield', format_string($quiz->name)));

if (!$settings || !$settings->enabled) {
    echo $OUTPUT->notification(get_string('notenabledforquiz', 'quizaccess_shield'), 'info');
}

// Mode tabs.
$tabs = [];
foreach (['overview', 'live', 'heatmap'] as $tabmode) {
    if (!has_capability($tabmode === 'live' ? 'quizaccess/shield:liveproctor' : 'quizaccess/shield:viewreports', $context)) {
        continue;
    }
    $tabs[] = new tabobject(
        $tabmode,
        new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cmid, 'mode' => $tabmode]),
        get_string('mode_' . $tabmode, 'quizaccess_shield')
    );
}
if (has_capability('quizaccess/shield:viewreports', $context)) {
    $tabs[] = new tabobject(
        'decoder',
        new moodle_url('/mod/quiz/accessrule/shield/decoder.php', ['id' => $cmid]),
        get_string('decoder', 'quizaccess_shield')
    );
}
echo $OUTPUT->tabtree($tabs, $mode === 'attempt' ? 'overview' : $mode);

switch ($mode) {
    case 'overview':
        $report = system_report_factory::create(attempts::class, $context, 'quizaccess_shield');
        echo html_writer::tag('p', get_string('overviewintro', 'quizaccess_shield'), ['class' => 'text-body-secondary']);
        echo $report->output();
        break;

    case 'attempt':
        $row = attempt_manager::get($attemptid);
        if (!$row || $row->quizid !== (int)$quiz->id || !group_access::can_see($cm, $row->userid)) {
            echo $OUTPUT->notification(get_string('noattemptdata', 'quizaccess_shield'), 'warning');
            break;
        }
        $user = core_user::get_user($row->userid);
        $hints = array_map(
            static fn($hint) => hint_engine::render($hint, $cm),
            $DB->get_records('quizaccess_shield_hints', ['attemptid' => $row->attemptid])
        );
        usort($hints, static fn($a, $b) => [hint_engine::severity_rank($a['severity']), -$a['weight']]
            <=> [hint_engine::severity_rank($b['severity']), -$b['weight']]);
        foreach ($hints as &$hint) {
            $hint['iscritical'] = $hint['severity'] === 'critical';
            $hint['iswarning'] = $hint['severity'] === 'warning';
            $hint['isinfo'] = $hint['severity'] === 'info';
            $hint['severitylabel'] = get_string('severity_' . $hint['severity'], 'quizaccess_shield');
            $hint['slots'] = str_replace(',', ', ', $hint['slots']);
        }
        unset($hint);
        $events = [];
        $records = $DB->get_records(
            'quizaccess_shield_events',
            ['attemptid' => $row->attemptid],
            'clientms DESC, id DESC',
            'id, eventtype, slot, weight, evidence, timecreated',
            0,
            300
        );
        foreach ($records as $record) {
            $evidence = json_decode((string)$record->evidence, true) ?: [];
            if (!empty($evidence['partneruserid']) && !group_access::can_see($cm, (int)$evidence['partneruserid'])) {
                unset($evidence['partneruserid'], $evidence['partnerattemptid']);
            }
            $parts = [];
            foreach ($evidence as $key => $value) {
                $parts[] = $key . ': ' . (is_bool($value) ? ($value ? 'yes' : 'no') : (string)$value);
            }
            $text = implode(', ', $parts);
            $events[] = [
                'time' => userdate($record->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
                'type' => $record->eventtype,
                'slot' => $record->slot,
                'weight' => (int)$record->weight,
                // Not shorten_text(): it takes a "less than" sign for the start of a tag.
                'evidence' => core_text::strlen($text) > 200 ? core_text::substr($text, 0, 199) . '…' : $text,
            ];
        }
        $essays = [];
        foreach (
            $DB->get_fieldset_sql(
                'SELECT DISTINCT slot FROM {quizaccess_shield_snapshots} WHERE attemptid = ? ORDER BY slot',
                [$row->attemptid]
            ) as $slot
        ) {
            $essays[] = ['slot' => (int)$slot, 'attemptid' => $row->attemptid];
        }
        $statusclass = ['clean' => 'text-bg-success', 'review' => 'text-bg-warning', 'flagged' => 'text-bg-danger'];
        echo $OUTPUT->render_from_template('quizaccess_shield/attempt_detail', [
            'fullname' => $user ? fullname($user) : '-',
            'score' => $row->riskscore,
            'status' => $row->status,
            'statuslabel' => get_string('status_' . $row->status, 'quizaccess_shield'),
            'statusclass' => $statusclass[$row->status] ?? 'text-bg-secondary',
            'heartbeats' => $row->heartbeatcount,
            'gaps' => $row->heartbeatgaps,
            'bypass' => (bool)$row->bypass,
            'hints' => $hints,
            'hashints' => !empty($hints),
            'essays' => $essays,
            'hasessays' => !empty($essays),
            'events' => $events,
            'hasevents' => !empty($events),
            'attemptid' => $row->attemptid,
            'reviewurl' => (new moodle_url('/mod/quiz/review.php', ['attempt' => $row->attemptid]))->out(false),
            'backurl' => (new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cmid]))->out(false),
        ]);
        report_viewed::fire($context, ['relateduserid' => $row->userid, 'other' => ['mode' => 'attempt']]);
        break;

    case 'live':
        echo html_writer::tag('p', get_string('liveintro', 'quizaccess_shield'), ['class' => 'text-body-secondary']);
        echo $OUTPUT->render_from_template('quizaccess_shield/live', [
            'cmid' => $cm->id,
            'interval' => 10,
            // Without the right to the reports, the page behind the button would refuse.
            'detailurl' => has_capability('quizaccess/shield:viewreports', $context)
                ? (new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cmid, 'mode' => 'attempt']))->out(false)
                : '',
        ]);
        $heat = heatmap::build((int)$quiz->id, $cm);
        echo $OUTPUT->heading(get_string('heatmap', 'quizaccess_shield'), 3, 'mt-4');
        echo $OUTPUT->render_from_template('quizaccess_shield/heatmap', $heat + ['hasslots' => !empty($heat['slots'])]);
        live_console_viewed::fire($context);
        break;

    case 'heatmap':
        $heat = heatmap::build((int)$quiz->id, $cm);
        echo $OUTPUT->render_from_template('quizaccess_shield/heatmap', $heat + ['hasslots' => !empty($heat['slots'])]);
        break;
}

if ($mode === 'overview' || $mode === 'heatmap') {
    report_viewed::fire($context, ['other' => ['mode' => $mode]]);
}

echo $OUTPUT->footer();
