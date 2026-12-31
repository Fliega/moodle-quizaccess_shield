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
 * Privacy provider.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_shield\local\attempt_manager;
use quizaccess_shield\local\hint_engine;
use quizaccess_shield\local\quiz_settings_store;
use quizaccess_shield\local\risk_scorer;

/**
 * Privacy provider: telemetry, hints and essay snapshots per quiz attempt.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('quizaccess_shield_attempts', [
            'userid' => 'privacy:metadata:attempts:userid',
            'attemptid' => 'privacy:metadata:attempts:attemptid',
            'riskscore' => 'privacy:metadata:attempts:riskscore',
            'status' => 'privacy:metadata:attempts:status',
            'heartbeatcount' => 'privacy:metadata:attempts:heartbeatcount',
            'canaryseed' => 'privacy:metadata:attempts:canaryseed',
            'bypass' => 'privacy:metadata:attempts:bypass',
            'timecreated' => 'privacy:metadata:attempts:timecreated',
        ], 'privacy:metadata:attempts');
        $collection->add_database_table('quizaccess_shield_events', [
            'attemptid' => 'privacy:metadata:events:attemptid',
            'eventtype' => 'privacy:metadata:events:eventtype',
            'slot' => 'privacy:metadata:events:slot',
            'evidence' => 'privacy:metadata:events:evidence',
            'timecreated' => 'privacy:metadata:events:timecreated',
        ], 'privacy:metadata:events');
        $collection->add_database_table('quizaccess_shield_hints', [
            'attemptid' => 'privacy:metadata:hints:attemptid',
            'hintcode' => 'privacy:metadata:hints:hintcode',
            'params' => 'privacy:metadata:hints:params',
            'timecreated' => 'privacy:metadata:hints:timecreated',
        ], 'privacy:metadata:hints');
        $collection->add_database_table('quizaccess_shield_snapshots', [
            'attemptid' => 'privacy:metadata:snapshots:attemptid',
            'charcount' => 'privacy:metadata:snapshots:charcount',
            'deltatype' => 'privacy:metadata:snapshots:deltatype',
            'timecreated' => 'privacy:metadata:snapshots:timecreated',
        ], 'privacy:metadata:snapshots');
        return $collection;
    }

    /**
     * Contexts holding data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :ctxlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {quizaccess_shield_attempts} sa ON sa.quizid = cm.instance
                 WHERE sa.userid = :userid";
        $contextlist = new contextlist();
        $params = ['ctxlevel' => CONTEXT_MODULE, 'modname' => 'quiz', 'userid' => $userid];
        $contextlist->add_from_sql($sql, $params);
        // The findings of another student can name this one, also when the own records are gone already.
        $like = $DB->sql_like('e.evidence', ':pattern');
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :ctxlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {quizaccess_shield_attempts} sa ON sa.quizid = cm.instance
                  JOIN {quizaccess_shield_events} e ON e.attemptid = sa.attemptid
                 WHERE e.eventtype = 'peer_collusion' AND $like";
        $contextlist->add_from_sql($sql, ['ctxlevel' => CONTEXT_MODULE, 'modname' => 'quiz',
            'pattern' => '%"partneruserid":' . $userid . ',%']);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;
        $quizid = self::quizid($userlist->get_context());
        if ($quizid) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {quizaccess_shield_attempts} WHERE quizid = :quizid',
                ['quizid' => $quizid]
            );
            $partners = [];
            $rs = $DB->get_recordset_sql("SELECT e.id, e.evidence
                                            FROM {quizaccess_shield_events} e
                                            JOIN {quizaccess_shield_attempts} sa ON sa.attemptid = e.attemptid
                                           WHERE sa.quizid = ? AND e.eventtype = 'peer_collusion'", [$quizid]);
            foreach ($rs as $event) {
                $partners[] = (int)((json_decode((string)$event->evidence, true) ?: [])['partneruserid'] ?? 0);
            }
            $rs->close();
            $userlist->add_users(array_values(array_unique(array_filter($partners))));
        }
    }

    /**
     * Export data of a user.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::quizid($context);
            if (!$quizid) {
                continue;
            }
            $rows = $DB->get_records('quizaccess_shield_attempts', ['quizid' => $quizid, 'userid' => $userid]);
            foreach ($rows as $row) {
                $subcontext = [get_string('pluginname', 'quizaccess_shield'), get_string('attempt', 'quizaccess_shield') .
                    ' ' . $row->attemptid];
                $events = [];
                foreach ($DB->get_records('quizaccess_shield_events', ['attemptid' => $row->attemptid], 'id') as $event) {
                    $evidence = json_decode((string)$event->evidence, true);
                    // Who the other student is belongs to the data of that student.
                    unset($evidence['partneruserid'], $evidence['partnerattemptid']);
                    $events[] = [
                        'type' => $event->eventtype,
                        'slot' => $event->slot,
                        'evidence' => $evidence,
                        'time' => transform::datetime($event->timecreated),
                    ];
                }
                $hints = [];
                foreach ($DB->get_records('quizaccess_shield_hints', ['attemptid' => $row->attemptid], 'id') as $hint) {
                    $params = json_decode((string)$hint->params, true) ?: [];
                    unset($params['partner']);
                    $hint->params = json_encode($params);
                    $rendered = hint_engine::render($hint);
                    $hints[] = ['title' => $rendered['title'], 'summary' => $rendered['summary'],
                        'time' => transform::datetime($hint->timemodified)];
                }
                $snapshots = [];
                foreach ($DB->get_records('quizaccess_shield_snapshots', ['attemptid' => $row->attemptid], 'id') as $snap) {
                    $snapshots[] = ['slot' => $snap->slot, 'characters' => $snap->charcount, 'change' => $snap->deltatype,
                        'time' => transform::datetime($snap->timecreated)];
                }
                writer::with_context($context)->export_data($subcontext, (object)[
                    'attemptid' => $row->attemptid,
                    'riskscore' => $row->riskscore,
                    'status' => $row->status,
                    'heartbeats' => $row->heartbeatcount,
                    'unmodifiedmarkup' => transform::yesno($row->bypass),
                    'started' => transform::datetime($row->timecreated),
                    'events' => $events,
                    'hints' => $hints,
                    'essaysnapshots' => $snapshots,
                ]);
            }
        }
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $quizid = self::quizid($context);
        if ($quizid) {
            attempt_manager::delete_attempts($DB->get_fieldset_select(
                'quizaccess_shield_attempts',
                'attemptid',
                'quizid = ?',
                [$quizid]
            ));
        }
    }

    /**
     * Delete data of one user.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Delete data of several users in one context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_users_in_context($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete data of users in a context, including references to them in other students' collusion evidence.
     *
     * @param \context $context
     * @param int[] $userids
     * @return void
     */
    private static function delete_users_in_context(\context $context, array $userids): void {
        global $DB;
        $quizid = self::quizid($context);
        if (!$quizid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        attempt_manager::delete_attempts($DB->get_fieldset_select(
            'quizaccess_shield_attempts',
            'attemptid',
            "quizid = :quizid AND userid $insql",
            $params
        ));
        foreach ($userids as $userid) {
            $like = $DB->sql_like('e.evidence', ':pattern');
            $affected = $DB->get_records_sql_menu(
                "SELECT e.id, e.attemptid
                                            FROM {quizaccess_shield_events} e
                                            JOIN {quizaccess_shield_attempts} sa ON sa.attemptid = e.attemptid
                                           WHERE sa.quizid = :quizid AND e.eventtype = :type AND $like",
                ['quizid' => $quizid, 'type' => 'peer_collusion', 'pattern' => '%"partneruserid":' . (int)$userid . ',%']
            );
            if (!$affected) {
                continue;
            }
            $DB->delete_records_list('quizaccess_shield_events', 'id', array_keys($affected));
            // The hint and the score of the other student came from the deleted event.
            $settings = quiz_settings_store::get($quizid);
            foreach (array_unique($affected) as $attemptid) {
                $row = attempt_manager::get((int)$attemptid);
                if ($row) {
                    risk_scorer::rescore($row, $settings ? $settings->tier : 1);
                }
            }
        }
    }

    /**
     * Quiz id of a module context, or 0.
     *
     * @param \context $context
     * @return int
     */
    private static function quizid(\context $context): int {
        if ($context->contextlevel != CONTEXT_MODULE) {
            return 0;
        }
        $cm = get_coursemodule_from_id('quiz', $context->instanceid, 0, false, IGNORE_MISSING);
        return $cm ? (int)$cm->instance : 0;
    }
}
