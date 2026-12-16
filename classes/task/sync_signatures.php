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
 * Scheduled task: signature feed sync.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\task;

use quizaccess_shield\event\signatures_synced;
use quizaccess_shield\local\signature_registry;

/**
 * Pulls the institutional extension signature feed, when one is configured.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_signatures extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksyncsignatures', 'quizaccess_shield');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        $url = trim((string)get_config('quizaccess_shield', 'threatfeedurl'));
        if ($url === '') {
            mtrace('quizaccess_shield: no signature feed configured.');
            return;
        }
        $result = signature_registry::sync_feed($url);
        set_config('feedresult', $result['ok'] ? '' : $result['error'], 'quizaccess_shield');
        mtrace('quizaccess_shield: feed ' . ($result['ok'] ? 'synced' : 'failed: ' . $result['error'])
            . " ({$result['extensions']} extensions, {$result['selectors']} selectors).");
        signatures_synced::fire(\context_system::instance(), signatures_synced::automatic([
            'extensions' => $result['extensions'],
            'selectors' => $result['selectors'],
            'result' => $result['ok'] ? 'ok' : 'error',
        ]));
    }
}
