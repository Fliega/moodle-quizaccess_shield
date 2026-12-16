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
 * Shared base for Shield events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\event;

/**
 * Shared base for Shield events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /**
     * Create and trigger an event.
     *
     * @param \context $context
     * @param array $data extra event data (objectid, relateduserid, other, userid)
     * @return static
     */
    public static function fire(\context $context, array $data = []): static {
        $event = static::create(['context' => $context] + $data);
        $event->trigger();
        return $event;
    }

    /**
     * Data for events of automatic work (cron, tasks): no acting person.
     *
     * @param array $other
     * @return array
     */
    public static function automatic(array $other): array {
        return ['userid' => 0, 'other' => ['automatic' => true] + $other];
    }
}
