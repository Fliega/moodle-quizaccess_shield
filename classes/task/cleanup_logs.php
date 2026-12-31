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
 * Scheduled task: telemetry retention.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\task;

use quizaccess_shield\event\logs_pruned;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\collusion_analyzer;
use quizaccess_shield\local\config;
use quizaccess_shield\local\schema_guard;

/**
 * Deletes telemetry older than the retention period, and data of attempts that no longer exist.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_logs extends \core\task\scheduled_task {
    /** Attempts handled per batch. */
    private const BATCH = 1000;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanuplogs', 'quizaccess_shield');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        $days = max(1, config::int('retentiondays'));
        $cutoff = time() - $days * DAYSECS;
        $start = microtime(true);
        $expired = 0;
        do {
            $ids = array_map('intval', array_column($DB->get_records_select(
                'quizaccess_shield_attempts',
                'timemodified < ?',
                [$cutoff],
                'id ASC',
                'id, attemptid',
                0,
                self::BATCH
            ), 'attemptid'));
            attempt_manager::delete_attempts($ids);
            $expired += count($ids);
        } while (count($ids) === self::BATCH);

        $orphans = $DB->get_fieldset_sql("SELECT sa.attemptid
                                            FROM {quizaccess_shield_attempts} sa
                                       LEFT JOIN {quiz_attempts} qa ON qa.id = sa.attemptid
                                           WHERE qa.id IS NULL");
        attempt_manager::delete_attempts($orphans);

        $quizids = $DB->get_fieldset_sql("SELECT DISTINCT sa.quizid
                                            FROM {quizaccess_shield_attempts} sa
                                            JOIN {quizaccess_shield_hints} h ON h.attemptid = sa.attemptid
                                           WHERE h.hintcode = 'peer_collusion'");
        foreach ($quizids as $quizid) {
            collusion_analyzer::forget_own_attempts((int)$quizid);
        }

        mtrace(sprintf(
            'quizaccess_shield: removed %d expired and %d orphaned attempt record(s) in %.2fs.',
            $expired,
            count($orphans),
            microtime(true) - $start
        ));
        if (schema_guard::drop_expired_tables($cutoff)) {
            mtrace('quizaccess_shield: dropped tables kept from an earlier version.');
        }
        if ($expired + count($orphans) > 0) {
            logs_pruned::fire(
                \context_system::instance(),
                logs_pruned::automatic(['days' => $days, 'attempts' => $expired + count($orphans)])
            );
        }
    }
}
