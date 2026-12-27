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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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
}
