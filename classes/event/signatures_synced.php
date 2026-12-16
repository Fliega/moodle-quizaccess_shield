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
 * Event signatures_synced.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\event;

/**
 * Event signatures_synced.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signatures_synced extends base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = null;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsignaturessynced', 'quizaccess_shield');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The extension signature feed was synced automatically: {$this->other['extensions']} "
            . "extension(s), {$this->other['selectors']} selector(s), result '{$this->other['result']}'.";
    }

    /**
     * Related URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/shield/status.php');
    }

    /**
     * Validate data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['extensions'])) {
            throw new \coding_exception("The 'extensions' value must be set in other.");
        }
        if (!isset($this->other['selectors'])) {
            throw new \coding_exception("The 'selectors' value must be set in other.");
        }
        if (!isset($this->other['result'])) {
            throw new \coding_exception("The 'result' value must be set in other.");
        }
    }

    /**
     * Other mapping for restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
