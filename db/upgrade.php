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
 * Upgrade steps for quizaccess_shield.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Version installed before this upgrade.
 * @return bool
 */
function xmldb_quizaccess_shield_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026121200) {
        // A site may carry an earlier or unrelated build of this component with another schema.
        // Bring every table in line with install.xml, keeping old data in renamed tables.
        \quizaccess_shield\local\schema_guard::reconcile();
        upgrade_plugin_savepoint(true, 2026121200, 'quizaccess', 'shield');
    }

    if ($oldversion < 2026122300) {
        // Hints about a deleted user stayed when the event behind them was deleted.
        $DB->delete_records_select(
            'quizaccess_shield_hints',
            "hintcode = :hintcode AND NOT EXISTS (
            SELECT 1
              FROM {quizaccess_shield_events} e
             WHERE e.attemptid = {quizaccess_shield_hints}.attemptid AND e.eventtype = :eventtype)",
            ['hintcode' => 'peer_collusion', 'eventtype' => 'peer_collusion']
        );
        // Tables kept from an earlier version are deleted when the retention period is over, counted from now.
        if (
            !get_config('quizaccess_shield', 'oldtablessince')
                && \quizaccess_shield\local\schema_guard::has_renamed_tables()
        ) {
            set_config('oldtablessince', time(), 'quizaccess_shield');
        }
        upgrade_plugin_savepoint(true, 2026122300, 'quizaccess', 'shield');
    }

    return true;
}
