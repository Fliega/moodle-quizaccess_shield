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
 * Ad hoc task: notify proctors of a flagged attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\task;

use quizaccess_shield\local\notifier;

/**
 * Sends the "attempt flagged" notification outside the student's request.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_flagged extends \core\task\adhoc_task {
    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        $data = $this->get_custom_data();
        $sent = notifier::send((int)($data->attemptid ?? 0));
        mtrace("quizaccess_shield: sent {$sent} notification(s) for attempt " . (int)($data->attemptid ?? 0) . '.');
    }
}
