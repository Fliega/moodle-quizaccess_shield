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
 * Admin settings for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use quizaccess_shield\admin\setting_feed_url;
use quizaccess_shield\admin\setting_int_range;
use quizaccess_shield\admin\setting_signatures;
use quizaccess_shield\local\config;
use quizaccess_shield\local\signals;

if ($hassiteconfig) {
    $ADMIN->add('modsettingsquizcat', new admin_externalpage(
        'quizaccess_shield_status',
        get_string('statuspage', 'quizaccess_shield'),
        new moodle_url('/mod/quiz/accessrule/shield/status.php'),
        'quizaccess/shield:manage'
    ));
    $ADMIN->add('modsettingsquizcat', new admin_externalpage(
        'quizaccess_shield_decoder',
        get_string('decoder', 'quizaccess_shield'),
        new moodle_url('/mod/quiz/accessrule/shield/decoder.php'),
        'quizaccess/shield:manage'
    ));
}

if ($ADMIN->fulltree) {
    $statusurl = new moodle_url('/mod/quiz/accessrule/shield/status.php');
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/intro',
        '',
        get_string('settingsintro', 'quizaccess_shield', $statusurl->out(false))
    ));

    // 1. General.
    $settings->add(new admin_setting_heading('quizaccess_shield/general', get_string('section_general', 'quizaccess_shield'), ''));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/enabled',
        get_string('enabled', 'quizaccess_shield'),
        get_string('enabled_desc', 'quizaccess_shield'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/defaultenabled',
        get_string('defaultenabled', 'quizaccess_shield'),
        get_string('defaultenabled_desc', 'quizaccess_shield'),
        0
    ));
    $settings->add(new admin_setting_configselect(
        'quizaccess_shield/defaulttier',
        get_string('defaulttier', 'quizaccess_shield'),
        get_string('defaulttier_desc', 'quizaccess_shield'),
        1,
        [
            1 => get_string('tier1', 'quizaccess_shield'),
            2 => get_string('tier2', 'quizaccess_shield'),
            3 => get_string('tier3', 'quizaccess_shield'),
        ]
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/disclosure',
        get_string('disclosure', 'quizaccess_shield'),
        get_string('disclosure_desc', 'quizaccess_shield'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/notifyflagged',
        get_string('notifyflagged', 'quizaccess_shield'),
        get_string('notifyflagged_desc', 'quizaccess_shield'),
        1
    ));

    // 2. Question types.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/qtypesheading',
        get_string('section_qtypes', 'quizaccess_shield'),
        get_string(
            'section_qtypes_desc',
            'quizaccess_shield',
            implode(', ', config::NEVER_MONITOR)
        )
    ));
    $choices = [];
    foreach (array_keys(core_component::get_plugin_list('qtype')) as $qtype) {
        if (in_array($qtype, config::NEVER_MONITOR, true) || in_array($qtype, ['random', 'missingtype'], true)) {
            continue;
        }
        $choices[$qtype] = get_string('pluginname', 'qtype_' . $qtype);
    }
    core_collator::asort($choices);
    $defaults = array_fill_keys(array_intersect(config::DEFAULT_QTYPES, array_keys($choices)), 1);
    $settings->add(new admin_setting_configmulticheckbox(
        'quizaccess_shield/qtypes',
        get_string('qtypes', 'quizaccess_shield'),
        get_string('qtypes_desc', 'quizaccess_shield'),
        $defaults,
        $choices
    ));
    $settings->add(new admin_setting_configtext(
        'quizaccess_shield/excludeqtypes',
        get_string('excludeqtypes', 'quizaccess_shield'),
        get_string('excludeqtypes_desc', 'quizaccess_shield'),
        '',
        PARAM_TEXT
    ));

    // 3. Telemetry and heartbeat.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/telemetry',
        get_string('section_telemetry', 'quizaccess_shield'),
        ''
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/heartbeatinterval',
        get_string('heartbeatinterval', 'quizaccess_shield'),
        get_string('heartbeatinterval_desc', 'quizaccess_shield'),
        15,
        10,
        120
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/heartbeatgap',
        get_string('heartbeatgap', 'quizaccess_shield'),
        get_string('heartbeatgap_desc', 'quizaccess_shield'),
        45,
        20,
        600
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/wpmthreshold',
        get_string('wpmthreshold', 'quizaccess_shield'),
        get_string('wpmthreshold_desc', 'quizaccess_shield'),
        110,
        60,
        300
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/maxevents',
        get_string('maxevents', 'quizaccess_shield'),
        get_string('maxevents_desc', 'quizaccess_shield'),
        3000,
        200,
        20000
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/maxsnapshots',
        get_string('maxsnapshots', 'quizaccess_shield'),
        get_string('maxsnapshots_desc', 'quizaccess_shield'),
        1500,
        0,
        10000
    ));

    // 4. Thresholds and weights.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/scoring',
        get_string('section_scoring', 'quizaccess_shield'),
        get_string('section_scoring_desc', 'quizaccess_shield')
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/reviewthreshold',
        get_string('reviewthreshold', 'quizaccess_shield'),
        get_string('reviewthreshold_desc', 'quizaccess_shield'),
        50,
        1,
        1000
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/flagthreshold',
        get_string('flagthreshold', 'quizaccess_shield'),
        get_string('flagthreshold_desc', 'quizaccess_shield'),
        100,
        1,
        1000
    ));
    foreach (signals::FINDINGS as $code => $definition) {
        $settings->add(new setting_int_range(
            'quizaccess_shield/weight_' . $code,
            get_string('weightfor', 'quizaccess_shield', get_string('hint_' . $code . '_title', 'quizaccess_shield')),
            get_string('weight_desc', 'quizaccess_shield', (object)['default' => $definition['weight'],
                'max' => $definition['max']]),
            $definition['weight'],
            0,
            200
        ));
    }

    // 5. Anti-scraping.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/antiscrape',
        get_string('section_antiscrape', 'quizaccess_shield'),
        get_string('section_antiscrape_desc', 'quizaccess_shield')
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/canary',
        get_string('canary', 'quizaccess_shield'),
        get_string('canary_desc', 'quizaccess_shield'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/homoglyphs',
        get_string('homoglyphs', 'quizaccess_shield'),
        get_string('homoglyphs_desc', 'quizaccess_shield'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_shield/classalias',
        get_string('classalias', 'quizaccess_shield'),
        get_string('classalias_desc', 'quizaccess_shield'),
        0
    ));

    // 6. Extension signatures.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/signaturesheading',
        get_string('section_signatures', 'quizaccess_shield'),
        get_string('section_signatures_desc', 'quizaccess_shield')
    ));
    $settings->add(new setting_signatures(
        'quizaccess_shield/signatures',
        get_string('signatures', 'quizaccess_shield'),
        get_string('signatures_desc', 'quizaccess_shield'),
        '',
        PARAM_RAW,
        60,
        10
    ));
    $settings->add(new setting_feed_url(
        'quizaccess_shield/threatfeedurl',
        get_string('threatfeedurl', 'quizaccess_shield'),
        get_string('threatfeedurl_desc', 'quizaccess_shield'),
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->add(new admin_setting_configtextarea(
        'quizaccess_shield/extallowlist',
        get_string('extallowlist', 'quizaccess_shield'),
        get_string('extallowlist_desc', 'quizaccess_shield'),
        '',
        PARAM_RAW,
        60,
        4
    ));

    // 7. Retention.
    $settings->add(new admin_setting_heading(
        'quizaccess_shield/retention',
        get_string('section_retention', 'quizaccess_shield'),
        ''
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/retentiondays',
        get_string('retentiondays', 'quizaccess_shield'),
        get_string('retentiondays_desc', 'quizaccess_shield'),
        180,
        1,
        3650
    ));
    $settings->add(new setting_int_range(
        'quizaccess_shield/collusionmaxattempts',
        get_string('collusionmaxattempts', 'quizaccess_shield'),
        get_string('collusionmaxattempts_desc', 'quizaccess_shield'),
        400,
        10,
        5000
    ));
}
