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
 * Event collusion_analysed.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\event;

/**
 * Event collusion_analysed.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class collusion_analysed extends base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = null;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventcollusionanalysed', 'quizaccess_shield');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The cohort analysis of the quiz with course module id '{$this->contextinstanceid}' "
            . "ran automatically over {$this->other['attempts']} attempt(s) and found "
            . "{$this->other['pairs']} pair(s).";
    }

    /**
     * Related URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $this->contextinstanceid, 'mode' => 'overview']);
    }

    /**
     * Validate data.
     *
     * @return void
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['attempts'])) {
            throw new \coding_exception("The 'attempts' value must be set in other.");
        }
        if (!isset($this->other['pairs'])) {
            throw new \coding_exception("The 'pairs' value must be set in other.");
        }
    }

    /**
     * Other mapping for restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return ['attempts' => self::NOT_MAPPED, 'pairs' => self::NOT_MAPPED];
    }
}
