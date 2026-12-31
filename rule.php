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
 * Quiz access rule quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\form\preflight_check_form;
use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_shield\event\disclosure_accepted;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\config;
use quizaccess_shield\local\quiz_settings_store;

/**
 * Shield: integrity telemetry, anti-scraping and proctor hints for quiz attempts.
 *
 * The rule never blocks an attempt and never changes grades. It adds telemetry to attempt pages,
 * an optional integrity disclosure (tier 2 and 3) and the per-quiz settings.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_shield extends access_rule_base {
    /** Page types that get telemetry. */
    private const TELEMETRY_PAGES = ['mod-quiz-attempt', 'mod-quiz-summary'];

    /**
     * Return a rule instance when Shield is enabled for the quiz.
     *
     * @param quiz_settings $quizobj
     * @param int $timenow
     * @param bool $canignoretimelimits
     * @return self|null
     */
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        if (!config::enabled()) {
            return null;
        }
        $quiz = $quizobj->get_quiz();
        if (empty($quiz->shieldenabled)) {
            return null;
        }
        return new self($quizobj, $timenow);
    }

    /**
     * Settings form fields.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     * @return void
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        if (!config::enabled()) {
            return;
        }
        $mform->addElement('header', 'shieldheader', get_string('settingsheader', 'quizaccess_shield'));

        $mform->addElement('selectyesno', 'shieldenabled', get_string('shieldenabled', 'quizaccess_shield'));
        $mform->setDefault('shieldenabled', config::int('defaultenabled'));
        $mform->addHelpButton('shieldenabled', 'shieldenabled', 'quizaccess_shield');

        $mform->addElement('select', 'shieldtier', get_string('shieldtier', 'quizaccess_shield'), [
            1 => get_string('tier1', 'quizaccess_shield'),
            2 => get_string('tier2', 'quizaccess_shield'),
            3 => get_string('tier3', 'quizaccess_shield'),
        ]);
        $mform->setDefault('shieldtier', max(1, min(3, config::int('defaulttier'))));
        $mform->addHelpButton('shieldtier', 'shieldtier', 'quizaccess_shield');
        $mform->hideIf('shieldtier', 'shieldenabled', 'eq', 0);

        foreach (['honeypot' => 1, 'decoy' => 1, 'scramble' => 0] as $name => $default) {
            $mform->addElement('advcheckbox', 'shield' . $name, get_string('shield' . $name, 'quizaccess_shield'));
            $mform->setDefault('shield' . $name, $default);
            $mform->addHelpButton('shield' . $name, 'shield' . $name, 'quizaccess_shield');
            $mform->hideIf('shield' . $name, 'shieldenabled', 'eq', 0);
        }

        $mform->addElement('advcheckbox', 'shieldcanvas', get_string('shieldcanvas', 'quizaccess_shield'));
        $mform->addHelpButton('shieldcanvas', 'shieldcanvas', 'quizaccess_shield');
        $mform->hideIf('shieldcanvas', 'shieldenabled', 'eq', 0);
        $mform->hideIf('shieldcanvas', 'shieldtier', 'neq', 3);

        $mform->addElement('static', 'shieldtier3advice', '', get_string('tier3advice', 'quizaccess_shield'));
        $mform->hideIf('shieldtier3advice', 'shieldenabled', 'eq', 0);
        $mform->hideIf('shieldtier3advice', 'shieldtier', 'neq', 3);
    }

    /**
     * Validate settings.
     *
     * @param array $errors
     * @param array $data
     * @param array $files
     * @param mod_quiz_mod_form $quizform
     * @return array
     */
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        if (!empty($data['shieldenabled']) && isset($data['shieldtier']) && !in_array((int)$data['shieldtier'], [1, 2, 3], true)) {
            $errors['shieldtier'] = get_string('error_tier', 'quizaccess_shield');
        }
        return $errors;
    }

    /**
     * Save settings.
     *
     * @param stdClass $quiz form data with the quiz id in ->id
     * @return void
     */
    public static function save_settings($quiz) {
        if (!isset($quiz->shieldenabled)) {
            // Quizzes created without the form (generators, web services) keep their current settings.
            return;
        }
        quiz_settings_store::save((int)$quiz->id, [
            'enabled' => (int)!empty($quiz->shieldenabled),
            'tier' => (int)($quiz->shieldtier ?? 1),
            'honeypot' => (int)!empty($quiz->shieldhoneypot),
            'decoy' => (int)!empty($quiz->shielddecoy),
            'scramble' => (int)!empty($quiz->shieldscramble),
            'canvas' => (int)!empty($quiz->shieldcanvas),
        ]);
    }

    /**
     * Delete settings and telemetry of a deleted quiz.
     *
     * @param stdClass $quiz
     * @return void
     */
    public static function delete_settings($quiz) {
        quiz_settings_store::delete((int)$quiz->id);
    }

    /**
     * Load settings together with the quiz.
     *
     * @param int $quizid
     * @return array
     */
    public static function get_settings_sql($quizid) {
        return [
            'shield.enabled AS shieldenabled, shield.tier AS shieldtier, shield.honeypot AS shieldhoneypot, '
                . 'shield.decoy AS shielddecoy, shield.scramble AS shieldscramble, shield.canvas AS shieldcanvas',
            'LEFT JOIN {quizaccess_shield_settings} shield ON shield.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Description on the quiz view page.
     *
     * @return array
     */
    public function description() {
        $messages = [];
        $tier = (int)($this->quiz->shieldtier ?? 1);
        if ($tier >= 2) {
            $messages[] = get_string('descriptionstudent', 'quizaccess_shield');
        }
        $context = $this->quizobj->get_context();
        if (has_capability('quizaccess/shield:viewreports', $context)) {
            $url = new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $this->quizobj->get_cmid()]);
            $messages[] = html_writer::link($url, get_string('openreport', 'quizaccess_shield'));
        } else if (has_capability('quizaccess/shield:liveproctor', $context)) {
            $url = new moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $this->quizobj->get_cmid(), 'mode' => 'live']);
            $messages[] = html_writer::link($url, get_string('openlive', 'quizaccess_shield'));
        }
        return $messages;
    }

    /**
     * Tier 2 and 3 show an integrity disclosure before an attempt starts or continues.
     *
     * @param int|null $attemptid
     * @return bool
     */
    public function is_preflight_check_required($attemptid) {
        global $SESSION;
        if ((int)($this->quiz->shieldtier ?? 1) < 2 || !config::bool('disclosure')) {
            return false;
        }
        return empty($SESSION->quizaccess_shield_ack[$this->quiz->id]);
    }

    /**
     * Disclosure fields.
     *
     * @param preflight_check_form $quizform
     * @param MoodleQuickForm $mform
     * @param int|null $attemptid
     * @return void
     */
    public function add_preflight_check_form_fields(preflight_check_form $quizform, MoodleQuickForm $mform, $attemptid) {
        $mform->addElement('header', 'shielddisclosureheader', get_string('disclosureheader', 'quizaccess_shield'));
        $mform->addElement('html', html_writer::div(get_string('disclosuretext', 'quizaccess_shield'), 'qsh-disclosure'));
        $mform->addElement('checkbox', 'shieldack', '', get_string('disclosureack', 'quizaccess_shield'));
    }

    /**
     * Validate the disclosure.
     *
     * @param array $data
     * @param array $files
     * @param array $errors
     * @param int|null $attemptid
     * @return array
     */
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        if (empty($data['shieldack'])) {
            $errors['shieldack'] = get_string('disclosurerequired', 'quizaccess_shield');
        }
        return $errors;
    }

    /**
     * Remember the acknowledgement for this session.
     *
     * @param int|null $attemptid
     * @return void
     */
    public function notify_preflight_check_passed($attemptid) {
        global $SESSION;
        $SESSION->quizaccess_shield_ack[$this->quiz->id] = true;
        disclosure_accepted::fire($this->quizobj->get_context(), ['other' => ['quizid' => (int)$this->quiz->id]]);
    }

    /**
     * Forget the acknowledgement when the attempt ends.
     *
     * @return void
     */
    public function current_attempt_finished() {
        global $SESSION;
        unset($SESSION->quizaccess_shield_ack[$this->quiz->id]);
    }

    /**
     * Add the boot script and the client modules to attempt pages.
     *
     * @param moodle_page $page
     * @return void
     */
    public function setup_attempt_page($page) {
        global $DB, $USER;
        if (!in_array($page->pagetype, self::TELEMETRY_PAGES, true)) {
            return;
        }
        $settings = quiz_settings_store::get((int)$this->quiz->id);
        if (!$settings || !$settings->enabled) {
            return;
        }
        $attemptid = optional_param('attempt', 0, PARAM_INT);
        if (!$attemptid) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, quiz, userid, state');
        if (
            !$attempt || (int)$attempt->quiz !== (int)$this->quiz->id || (int)$attempt->userid !== (int)$USER->id
                || $attempt->state !== 'inprogress'
        ) {
            return;
        }
        $context = $this->quizobj->get_context();
        // No "doanything": admins and managers get the protected view unless the capability is given explicitly.
        $bypass = has_capability('quizaccess/shield:bypassobfuscation', $context, null, false);
        $row = attempt_manager::ensure((int)$this->quiz->id, (int)$attempt->id, (int)$attempt->userid);
        if ((int)$row->bypass !== (int)$bypass) {
            $DB->set_field('quizaccess_shield_attempts', 'bypass', (int)$bypass, ['id' => $row->id]);
        }
        $antiscrape = $page->pagetype === 'mod-quiz-attempt';
        $config = attempt_manager::client_config($row, $settings, (int)$this->quizobj->get_cmid(), $bypass, $antiscrape);

        // Loaded in <head> so that the prototype traps exist before extension scripts injected into the page run.
        $version = (int)get_config('quizaccess_shield', 'version');
        $page->requires->js(new moodle_url('/mod/quiz/accessrule/shield/js/boot.js', ['v' => $version]), true);
        $page->requires->js_call_amd('quizaccess_shield/main', 'init', [$config]);
    }
}
