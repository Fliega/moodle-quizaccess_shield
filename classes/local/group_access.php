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
 * Actor helper for audit records and events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Limits what a user sees to the students of their groups when a quiz uses separate groups.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class group_access {
    /**
     * Groups whose students a user may see.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param int $viewerid 0 for the current user
     * @return int[]|null group ids, null when all students are visible
     */
    public static function allowed_groups(\stdClass|\cm_info $cm, int $viewerid = 0): ?array {
        global $USER;
        $viewerid = $viewerid ?: (int)$USER->id;
        if (
            groups_get_activity_groupmode($cm) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id), $viewerid)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_activity_allowed_groups($cm, $viewerid)));
    }

    /**
     * SQL condition for the students the current user may see.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param string $useridfield field with the student id, for example "sa.userid"
     * @param string $prefix prefix of the parameter names
     * @return array [string condition, array named parameters]
     */
    public static function sql(\stdClass|\cm_info $cm, string $useridfield, string $prefix = 'qshgroup'): array {
        global $DB;
        $groups = self::allowed_groups($cm);
        if ($groups === null) {
            return ['1 = 1', []];
        }
        if (!$groups) {
            return ['1 = 0', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, $prefix);
        $sql = "EXISTS (SELECT 1
                          FROM {groups_members} qshgm
                         WHERE qshgm.userid = $useridfield AND qshgm.groupid $insql)";
        return [$sql, $params];
    }

    /**
     * Whether a user may see a student.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param int $studentid
     * @param int $viewerid 0 for the current user
     * @return bool
     */
    public static function can_see(\stdClass|\cm_info $cm, int $studentid, int $viewerid = 0): bool {
        $groups = self::allowed_groups($cm, $viewerid);
        if ($groups === null) {
            return true;
        }
        foreach ($groups as $groupid) {
            if (groups_is_member($groupid, $studentid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Refuse access to a student of another group.
     *
     * @param \stdClass|\cm_info $cm course module of the quiz
     * @param int $studentid
     * @return void
     * @throws \required_capability_exception
     */
    public static function require_can_see(\stdClass|\cm_info $cm, int $studentid): void {
        if (!self::can_see($cm, $studentid)) {
            throw new \required_capability_exception(
                \context_module::instance($cm->id),
                'moodle/site:accessallgroups',
                'nopermissions',
                ''
            );
        }
    }
}
