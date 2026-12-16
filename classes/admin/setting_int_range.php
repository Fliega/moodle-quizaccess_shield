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
 * Admin setting: integer within a range.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\admin;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Integer setting with a minimum and a maximum.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_int_range extends \admin_setting_configtext {
    /** @var int */
    protected $min;
    /** @var int */
    protected $max;

    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     * @param int $default
     * @param int $min
     * @param int $max
     */
    public function __construct($name, $visiblename, $description, $default, int $min, int $max) {
        $this->min = $min;
        $this->max = $max;
        parent::__construct($name, $visiblename, $description, $default, PARAM_INT, 6);
    }

    /**
     * Validate the value.
     *
     * @param string $data
     * @return true|string
     */
    public function validate($data) {
        if (!is_numeric($data) || (string)(int)$data !== trim((string)$data)) {
            return get_string('error_integer', 'quizaccess_shield');
        }
        if ((int)$data < $this->min || (int)$data > $this->max) {
            return get_string('error_range', 'quizaccess_shield', (object)['min' => $this->min, 'max' => $this->max]);
        }
        return true;
    }
}
