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
 * Cached per-quiz Shield settings.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Loads and saves per-quiz settings through the application cache.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_settings_store {
    /** Setting fields with their defaults. */
    public const FIELDS = [
        'enabled' => 0,
        'tier' => 1,
        'honeypot' => 1,
        'decoy' => 1,
        'scramble' => 0,
        'canvas' => 0,
    ];

    /**
     * Settings of a quiz, or null when Shield was never configured for it.
     *
     * @param int $quizid
     * @return \stdClass|null
     */
    public static function get(int $quizid): ?\stdClass {
        global $DB;
        $cache = \cache::make('quizaccess_shield', 'quizsettings');
        $cached = $cache->get($quizid);
        if ($cached !== false) {
            return $cached ?: null;
        }
        $record = $DB->get_record('quizaccess_shield_settings', ['quizid' => $quizid]);
        if ($record) {
            foreach (array_keys(self::FIELDS) as $field) {
                $record->$field = (int)$record->$field;
            }
            $record->id = (int)$record->id;
            $record->quizid = (int)$record->quizid;
            $record->collusionrun = (int)$record->collusionrun;
        }
        // Cache misses as an empty array so that quizzes without Shield do not query every time.
        $cache->set($quizid, $record ?: []);
        return $record ?: null;
    }

    /**
     * Whether Shield is active for a quiz.
     *
     * @param int $quizid
     * @return bool
     */
    public static function is_active(int $quizid): bool {
        $settings = self::get($quizid);
        return $settings && $settings->enabled && config::enabled();
    }

    /**
     * Save settings for a quiz.
     *
     * @param int $quizid
     * @param array $values field => value, missing fields keep their current value or default
     * @return void
     */
    public static function save(int $quizid, array $values): void {
        global $DB;
        $record = $DB->get_record('quizaccess_shield_settings', ['quizid' => $quizid]);
        $data = $record ?: (object)array_merge(['quizid' => $quizid, 'collusionrun' => 0], self::FIELDS);
        foreach (self::FIELDS as $field => $default) {
            if (array_key_exists($field, $values)) {
                $data->$field = (int)$values[$field];
            }
        }
        $data->tier = max(1, min(3, (int)$data->tier));
        if ($data->tier < 3) {
            $data->canvas = 0;
        }
        $data->timemodified = time();
        if ($record) {
            $DB->update_record('quizaccess_shield_settings', $data);
        } else {
            $DB->insert_record('quizaccess_shield_settings', $data);
        }
        \cache::make('quizaccess_shield', 'quizsettings')->delete($quizid);
    }

    /**
     * Delete the settings and all telemetry of a quiz.
     *
     * @param int $quizid
     * @return void
     */
    public static function delete(int $quizid): void {
        global $DB;
        $attemptids = $DB->get_fieldset_select('quizaccess_shield_attempts', 'attemptid', 'quizid = ?', [$quizid]);
        attempt_manager::delete_attempts($attemptids);
        $DB->delete_records('quizaccess_shield_settings', ['quizid' => $quizid]);
        \cache::make('quizaccess_shield', 'quizsettings')->delete($quizid);
    }
}
