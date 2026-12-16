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
 * Admin status page.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use quizaccess_shield\local\config;
use quizaccess_shield\local\signature_registry;

admin_externalpage_setup('quizaccess_shield_status');
require_capability('quizaccess/shield:manage', context_system::instance());

$yes = get_string('yes');
$no = get_string('no');
$checks = [];

$checks[] = [
    'label' => get_string('enabled', 'quizaccess_shield'),
    'ok' => config::enabled(),
    'value' => config::enabled() ? $yes : $no,
    'advice' => config::enabled() ? '' : get_string('status_enable_advice', 'quizaccess_shield'),
];

$qtypes = config::monitored_qtypes();
$checks[] = [
    'label' => get_string('qtypes', 'quizaccess_shield'),
    'ok' => !empty($qtypes),
    'value' => $qtypes ? implode(', ', $qtypes) : '-',
    'advice' => $qtypes ? '' : get_string('status_qtypes_advice', 'quizaccess_shield'),
];

$registry = signature_registry::get();
$synced = (int)get_config('quizaccess_shield', 'feedsynced');
$feederror = (string)get_config('quizaccess_shield', 'feedresult');
$checks[] = [
    'label' => get_string('section_signatures', 'quizaccess_shield'),
    'ok' => !empty($registry['extensions']) && $feederror === '',
    'value' => get_string('status_signatures', 'quizaccess_shield', (object)[
        'extensions' => count($registry['extensions']),
        'selectors' => count($registry['selectors']),
        'synced' => $synced ? userdate($synced) : get_string('never'),
    ]),
    'advice' => $feederror !== '' ? $feederror
        : (empty($registry['extensions']) ? get_string('status_signatures_advice', 'quizaccess_shield') : ''),
];

$checks[] = [
    'label' => get_string('retentiondays', 'quizaccess_shield'),
    'ok' => true,
    'value' => format_time(config::int('retentiondays') * DAYSECS),
    'advice' => '',
];

$quizzes = $DB->count_records('quizaccess_shield_settings', ['enabled' => 1]);
$attempts = $DB->count_records('quizaccess_shield_attempts');
$checks[] = [
    'label' => get_string('status_usage', 'quizaccess_shield'),
    'ok' => true,
    'value' => get_string('status_usage_value', 'quizaccess_shield', (object)['quizzes' => $quizzes, 'attempts' => $attempts]),
    'advice' => '',
];

foreach ([\quizaccess_shield\task\cleanup_logs::class, \quizaccess_shield\task\analyse_collusion::class] as $classname) {
    $task = \core\task\manager::get_scheduled_task($classname);
    $lastrun = $task ? (int)$task->get_last_run_time() : 0;
    $checks[] = [
        'label' => $task ? $task->get_name() : $classname,
        'ok' => $lastrun > time() - 2 * DAYSECS,
        'value' => $lastrun ? userdate($lastrun) : get_string('never'),
        'advice' => $lastrun > time() - 2 * DAYSECS ? '' : get_string('status_cron_advice', 'quizaccess_shield'),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('statuspage', 'quizaccess_shield'));
echo $OUTPUT->render_from_template('quizaccess_shield/status', [
    'checks' => $checks,
    'settingsurl' => (new moodle_url('/admin/category.php', ['category' => 'modsettingsquizcat']))->out(false),
    'decoderurl' => (new moodle_url('/mod/quiz/accessrule/shield/decoder.php'))->out(false),
]);
echo $OUTPUT->footer();
