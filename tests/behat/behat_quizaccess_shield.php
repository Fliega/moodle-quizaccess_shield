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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

/**
 * Steps for Quiz Shield.
 *
 * @package    quizaccess_shield
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quizaccess_shield extends behat_base {
    /**
     * Ends the login of a person while a page is open in the browser.
     *
     * @Given the login of :username has ended during the attempt with Quiz Shield
     * @param string $username User name.
     */
    public function the_login_has_ended(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Pretends that the last request of a person was some time ago.
     *
     * @Given the login of :username was unused for :minutes minutes during the attempt with Quiz Shield
     * @param string $username User name.
     * @param int $minutes Minutes.
     */
    public function the_login_was_unused(string $username, int $minutes): void {
        global $DB;
        $params = ['userid' => $this->get_user_id_by_identifier($username)];
        $DB->set_field('sessions', 'timemodified', time() - $minutes * MINSECS, $params);
    }

    /**
     * Checks how long ago the login of a person was extended.
     *
     * @Then the login of :username should have been extended by Quiz Shield
     * @param string $username User name.
     */
    public function the_login_should_have_been_extended(string $username): void {
        global $DB;
        $params = ['userid' => $this->get_user_id_by_identifier($username)];
        if ($DB->get_field('sessions', 'MAX(timemodified)', $params) < time() - MINSECS) {
            throw new \Behat\Mink\Exception\ExpectationException('The login was not extended.', $this->getSession());
        }
    }

    /**
     * Copies a text somewhere else and pastes it into the answer field of the only question on the page, with the keyboard.
     *
     * @When I paste :text into the answer protected by Shield
     * @param string $text The text.
     */
    public function i_paste_into_the_answer(string $text): void {
        $this->execute_script('
            const source = document.createElement("textarea");
            source.id = "shield-paste-source";
            source.value = ' . json_encode($text) . ';
            document.body.append(source);
            source.select();');
        self::type_keys($this->getSession(), [behat_keys::CONTROL, 'c', behat_keys::NULL]);
        $this->execute_script('
            document.getElementById("shield-paste-source").remove();
            document.querySelector(".que .answer input, .que .answer textarea").focus();');
        self::type_keys($this->getSession(), [behat_keys::CONTROL, 'v', behat_keys::NULL]);
    }

    /**
     * Checks whether the last paste was recorded as text that holds the watermark of a question.
     *
     * @Then the last paste should be recorded by Shield as :kind
     * @param string $kind "own text" or "question text".
     */
    public function the_last_paste_should_be_recorded_as(string $kind): void {
        global $DB;
        $evidence = $this->spin(static function () use ($DB) {
            $events = $DB->get_records('quizaccess_shield_events', ['eventtype' => 'paste'], 'id DESC', 'evidence', 0, 1);
            return $events ? json_decode(reset($events)->evidence, true) : false;
        }, [], self::get_extended_timeout());
        if ($evidence['homoglyph'] !== ($kind === 'question text')) {
            throw new \Behat\Mink\Exception\ExpectationException('Recorded: ' . json_encode($evidence), $this->getSession());
        }
    }

    /**
     * Opens the page of the attempt in a second tab and stays in the first one.
     *
     * @When I open the attempt with Quiz Shield in a second tab
     */
    public function i_open_a_second_tab(): void {
        $this->execute_script('window.open(window.location.href);');
    }

    /**
     * Checks that the server accepted the heartbeats, apart from one at the moment another page was loaded.
     *
     * @Then the heartbeats of the attempt should be accepted by Quiz Shield
     */
    public function the_heartbeats_should_be_accepted(): void {
        global $DB;
        $accepted = (int) $DB->get_field('quizaccess_shield_attempts', 'MAX(heartbeatcount)', []);
        $refused = $DB->count_records('quizaccess_shield_events', ['eventtype' => 'heartbeat_invalid']);
        if ($accepted < 3 || $refused > 1) {
            throw new \Behat\Mink\Exception\ExpectationException("Accepted: $accepted, refused: $refused.", $this->getSession());
        }
    }

    /**
     * Pages of Shield: "Report", "Live", "Heatmap" and "Decoder" of a quiz, and "Attempt" for "quiz > username".
     *
     * A third name opens the attempt through the address of another quiz: "quiz > username > other quiz".
     *
     * @param string $type Kind of page.
     * @param string $identifier Names, see above.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        [$quizname, $username, $through] = array_pad(array_map('trim', explode('>', $identifier)), 3, '');
        $id = $this->get_course_module_for_identifier($through ?: $quizname)->id;
        $folder = '/mod/quiz/accessrule/shield/';
        switch (strtolower($type)) {
            case 'report':
                return new moodle_url($folder . 'report.php', ['id' => $id]);
            case 'live':
            case 'heatmap':
                return new moodle_url($folder . 'report.php', ['id' => $id, 'mode' => strtolower($type)]);
            case 'decoder':
                return new moodle_url($folder . 'decoder.php', ['id' => $id]);
            case 'attempt':
                $attemptid = $this->newest_attempt($quizname, $username)->id;
                return new moodle_url($folder . 'report.php', ['id' => $id, 'mode' => 'attempt', 'attempt' => $attemptid]);
            default:
                throw new Exception("Unknown page of Shield: $type");
        }
    }

    /**
     * The newest attempt of a person at a quiz.
     *
     * @param string $quizname
     * @param string $username
     * @return stdClass
     */
    private function newest_attempt(string $quizname, string $username): stdClass {
        global $DB;
        $params = [
            'quiz' => $DB->get_field('quiz', 'id', ['name' => $quizname], MUST_EXIST),
            'userid' => $this->get_user_id_by_identifier($username),
        ];
        $attempts = $DB->get_records('quiz_attempts', $params, 'id DESC', '*', 0, 1);
        return reset($attempts);
    }

    /**
     * Asks for a page with the login of the current person and expects a refusal. Opening it would end the scenario.
     *
     * @Then the :type page of :identifier should be refused by Quiz Shield
     * @param string $type Kind of page, see resolve_page_instance_url().
     * @param string $identifier Names, see resolve_page_instance_url().
     */
    public function the_page_should_be_refused(string $type, string $identifier): void {
        $url = json_encode($this->resolve_page_instance_url($type, $identifier)->out(false));
        $this->execute_script("window.shieldAnswer = null;
            fetch($url).then((answer) => answer.text().then((text) => {
                const page = new DOMParser().parseFromString(text, 'text/html');
                const error = page.querySelector('[data-rel=\"fatalerror\"]');
                window.shieldAnswer = error ? 'refused' : answer.url + ' ' + page.title;
            }));");
        $answer = $this->spin(fn() => $this->evaluate_script('window.shieldAnswer'), [], self::get_extended_timeout());
        if ($answer !== 'refused' && !preg_match('~/(login|enrol)/index\.php~', $answer)) {
            throw new \Behat\Mink\Exception\ExpectationException("Not refused: $answer", $this->getSession());
        }
    }

    /**
     * Puts a copy of a question text, as it was shown to a person, into the decoder.
     *
     * @When I enter a leak of :username from :quizname into the decoder of Quiz Shield
     * @param string $username User name.
     * @param string $quizname Name of the quiz.
     */
    public function i_enter_a_leak(string $username, string $quizname): void {
        $attempt = $this->newest_attempt($quizname, $username);
        $hidden = \quizaccess_shield\local\watermark::canary((int)$attempt->userid, (int)$attempt->id);
        $this->execute_script('document.querySelector("[name=leaked]").value = '
            . json_encode('TCP guarantees' . $hidden . ' in-order delivery.') . ';');
    }

    /**
     * Checks that an event of a kind has arrived, also when it was sent while the page was left.
     *
     * @Then Quiz Shield should have recorded a :type event for question :slot
     * @param string $type Event type.
     * @param int $slot Slot of the question.
     */
    public function an_event_should_be_recorded(string $type, int $slot): void {
        global $DB;
        $this->spin(static function () use ($DB, $type, $slot) {
            return $DB->record_exists('quizaccess_shield_events', ['eventtype' => $type, 'slot' => $slot]);
        }, [], self::get_extended_timeout());
    }
}
