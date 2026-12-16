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
 * Admin setting: signature registry JSON.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\admin;

use quizaccess_shield\local\signature_registry;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Text area for the local signature registry, validated as JSON.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_signatures extends \admin_setting_configtextarea {
    /**
     * Validate the registry.
     *
     * @param string $data
     * @return true|string
     */
    public function validate($data) {
        $errors = [];
        signature_registry::parse((string)$data, $errors);
        return $errors ? implode(' ', array_slice($errors, 0, 5)) : true;
    }

    /**
     * Save and drop the cached registry.
     *
     * @param string $data
     * @return string
     */
    public function write_setting($data) {
        $result = parent::write_setting($data);
        signature_registry::purge();
        return $result;
    }
}
