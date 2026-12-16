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
 * Typed access to plugin configuration.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Typed access to admin settings with safe defaults.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config {
    /** Question types that are never touched: interactive widgets that serialise state themselves. */
    public const NEVER_MONITOR = ['drawing', 'jme', 'ddimageortext', 'ddmarker', 'ddwtos', 'coderunner', 'lti'];

    /** Default monitored question types. */
    public const DEFAULT_QTYPES = ['multichoice', 'truefalse', 'shortanswer', 'essay', 'match', 'gapselect', 'numerical'];

    /** Defaults for numeric settings. */
    public const DEFAULTS = [
        'enabled' => 1,
        'defaultenabled' => 0,
        'defaulttier' => 1,
        'heartbeatinterval' => 15,
        'heartbeatgap' => 45,
        'reviewthreshold' => 50,
        'flagthreshold' => 100,
        'wpmthreshold' => 110,
        'readfloor' => 250,
        'retentiondays' => 180,
        'maxevents' => 3000,
        'maxsnapshots' => 1500,
        'disclosure' => 1,
        'notifyflagged' => 1,
        'canary' => 1,
        'homoglyphs' => 1,
        'classalias' => 0,
        'collusionmaxattempts' => 400,
    ];

    /**
     * Read an integer setting.
     *
     * @param string $name
     * @return int
     */
    public static function int(string $name): int {
        $value = get_config('quizaccess_shield', $name);
        if ($value === false || $value === '' || !is_numeric($value)) {
            return (int)(self::DEFAULTS[$name] ?? 0);
        }
        return (int)$value;
    }

    /**
     * Read a boolean setting.
     *
     * @param string $name
     * @return bool
     */
    public static function bool(string $name): bool {
        return self::int($name) === 1;
    }

    /**
     * Whether the plugin is enabled site-wide.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return self::bool('enabled');
    }

    /**
     * Question types that are monitored, minus the ones that are never monitored.
     *
     * @return string[]
     */
    public static function monitored_qtypes(): array {
        $raw = get_config('quizaccess_shield', 'qtypes');
        $qtypes = ($raw === false) ? self::DEFAULT_QTYPES : array_filter(array_map('trim', explode(',', (string)$raw)));
        return array_values(array_diff($qtypes, self::excluded_qtypes()));
    }

    /**
     * Question types that are never monitored (fixed list plus admin additions).
     *
     * @return string[]
     */
    public static function excluded_qtypes(): array {
        $extra = (string)get_config('quizaccess_shield', 'excludeqtypes');
        $extra = array_filter(array_map('trim', preg_split('/[\s,]+/', $extra) ?: []));
        $extra = array_filter($extra, static fn($q) => preg_match('/^[a-z0-9_]+$/', $q));
        return array_values(array_unique(array_merge(self::NEVER_MONITOR, $extra)));
    }

    /**
     * Extension ids the admin has declared harmless (assistive tools, password managers).
     *
     * @return string[]
     */
    public static function extension_allowlist(): array {
        $raw = (string)get_config('quizaccess_shield', 'extallowlist');
        $ids = array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: []));
        return array_values(array_unique(array_map('strtolower', $ids)));
    }
}
