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
 * Leak decoder: finds canaries and homoglyph fingerprints in leaked text.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');

use quizaccess_shield\event\leak_decoded;
use quizaccess_shield\form\decoder_form;
use quizaccess_shield\local\group_access;
use quizaccess_shield\local\watermark;

$cmid = optional_param('id', 0, PARAM_INT);

if ($cmid) {
    // Quiz level: teachers decode leaks of their own quiz only.
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
    $course = get_course($cm->course);
    require_login($course, false, $cm);
    $context = context_module::instance($cm->id);
    require_capability('quizaccess/shield:viewreports', $context);
    $quiz = $DB->get_record('quiz', ['id' => $cm->instance], 'id, name', MUST_EXIST);
    $PAGE->set_url(new moodle_url('/mod/quiz/accessrule/shield/decoder.php', ['id' => $cmid]));
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('report');
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->activityheader->disable();
} else {
    // Site level: any attempt on the site, for managers.
    require_once($CFG->libdir . '/adminlib.php');
    admin_externalpage_setup('quizaccess_shield_decoder');
    $context = context_system::instance();
    require_capability('quizaccess/shield:manage', $context);
    $quiz = null;
}
$PAGE->set_title(get_string('decoder', 'quizaccess_shield'));

$form = new decoder_form(null, ['cmid' => $cmid]);
$results = null;

if ($data = $form->get_data()) {
    $text = (string)$data->leaked;
    $matches = [];
    $seen = [];

    // 1. Zero-width canaries: exact user and attempt, checksum verified.
    foreach (watermark::decode_all($text) as $found) {
        $params = ['attemptid' => $found['attemptid']];
        $sql = "SELECT sa.attemptid, sa.userid, sa.quizid, sa.canaryseed, q.name AS quizname
                  FROM {quizaccess_shield_attempts} sa
                  JOIN {quiz} q ON q.id = sa.quizid
                 WHERE sa.attemptid = :attemptid";
        $row = $DB->get_record_sql($sql, $params);
        // Teachers only see attempts of their quiz and their groups; the canary must also agree with the stored owner.
        $visible = !$quiz || ($row && (int)$row->quizid === (int)$quiz->id && group_access::can_see($cm, (int)$row->userid));
        $known = $row && (int)$row->userid === $found['userid'] && $visible;
        if (!$known && $quiz) {
            continue;
        }
        $user = $known ? core_user::get_user($found['userid']) : null;
        $detailurl = '';
        $method = 'method_canary';
        if ($known) {
            $signed = watermark::is_signed($text, $found['userid'], $found['attemptid'], (string)$row->canaryseed);
            $method = $signed ? 'method_canarysigned' : 'method_canaryunsigned';
            $targetcm = $cmid ?: (int)get_coursemodule_from_instance('quiz', $row->quizid, 0, false, MUST_EXIST)->id;
            $detailurl = (new moodle_url(
                '/mod/quiz/accessrule/shield/report.php',
                ['id' => $targetcm, 'mode' => 'attempt', 'attempt' => $found['attemptid']]
            ))->out(false);
        }
        $matches[] = [
            'fullname' => $user ? fullname($user) : get_string('unknownuserid', 'quizaccess_shield', $found['userid']),
            'quiz' => $known ? format_string($row->quizname, true, ['escape' => false]) : '-',
            'attemptid' => $found['attemptid'],
            'userid' => $found['userid'],
            'method' => get_string($method, 'quizaccess_shield'),
            'occurrences' => $found['occurrences'],
            'known' => $known,
            'detailurl' => $detailurl,
        ];
        $seen[$found['attemptid']] = true;
    }

    // 2. Homoglyph fingerprint: compares the leak with the seed of every attempt of this quiz.
    if ($quiz && !empty($data->homoglyphscan) && watermark::has_homoglyphs($text)) {
        [$groupsql, $groupparams] = group_access::sql($cm, '{quizaccess_shield_attempts}.userid');
        $rs = $DB->get_recordset_select(
            'quizaccess_shield_attempts',
            "quizid = :quizid AND $groupsql",
            ['quizid' => $quiz->id] + $groupparams,
            '',
            'id, attemptid, userid, canaryseed',
            0,
            20000
        );
        $candidates = [];
        $visible = watermark::strip_instruction($text);
        foreach ($rs as $row) {
            $score = watermark::homoglyph_score($visible, (string)$row->canaryseed);
            if ($score['matches'] >= 3 && $score['score'] >= 0.8) {
                $candidates[] = ['row' => $row, 'score' => $score];
            }
        }
        $rs->close();
        usort($candidates, static fn($a, $b) => $b['score']['matches'] <=> $a['score']['matches']);
        foreach (array_slice($candidates, 0, 10) as $candidate) {
            $row = $candidate['row'];
            if (isset($seen[(int)$row->attemptid])) {
                continue;
            }
            $user = core_user::get_user($row->userid);
            $matches[] = [
                'fullname' => $user ? fullname($user) : '-',
                'quiz' => format_string($quiz->name, true, ['escape' => false]),
                'attemptid' => (int)$row->attemptid,
                'userid' => (int)$row->userid,
                'method' => get_string('method_homoglyph', 'quizaccess_shield', (object)[
                    'matches' => $candidate['score']['matches'],
                    'mismatches' => $candidate['score']['mismatches'],
                ]),
                'occurrences' => $candidate['score']['matches'],
                'known' => true,
                'detailurl' => (new moodle_url(
                    '/mod/quiz/accessrule/shield/report.php',
                    ['id' => $cmid, 'mode' => 'attempt', 'attempt' => $row->attemptid]
                ))->out(false),
            ];
        }
    }

    $hg = 0;
    foreach (watermark::HOMOGLYPHS as $glyph) {
        $hg += substr_count($text, $glyph);
    }
    $results = [
        'chars' => core_text::strlen($text),
        'zwcount' => substr_count($text, watermark::ZW0) + substr_count($text, watermark::ZW1),
        'homoglyphcount' => $hg,
        'matches' => $matches,
        'hasmatches' => !empty($matches),
        'nomatchmessage' => get_string('decodernomatch', 'quizaccess_shield'),
    ];
    // Log counts only, never the leaked text.
    leak_decoded::fire($context, ['other' => ['found' => count($matches)]]);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('decoder', 'quizaccess_shield') . ($quiz ? ': ' . format_string($quiz->name) : ''));
echo html_writer::tag('p', get_string('decoderintro', 'quizaccess_shield'), ['class' => 'text-body-secondary']);
echo html_writer::start_div('row g-4');
echo html_writer::start_div('col-lg-6');
$form->display();
echo html_writer::end_div();
echo html_writer::start_div('col-lg-6');
if ($results) {
    echo $OUTPUT->render_from_template('quizaccess_shield/decoder_results', $results);
} else {
    echo html_writer::div(get_string('decoderwaiting', 'quizaccess_shield'), 'qsh-decoder-empty text-body-secondary');
}
echo html_writer::end_div();
echo html_writer::end_div();
echo $OUTPUT->footer();
