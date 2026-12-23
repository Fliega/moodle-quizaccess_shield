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
 * Schema guard: aligns existing tables with install.xml.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/ddllib.php');

/**
 * Aligns the plugin tables with install.xml when an earlier or foreign build left other columns behind.
 *
 * A table whose columns differ is renamed (data kept) and created again; missing tables are created.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_guard {
    /** @var string Prefix of tables renamed by the guard. */
    public const RENAMED_PREFIX = 'qsh_old_';

    /**
     * Path of install.xml.
     *
     * @return string
     */
    public static function install_file(): string {
        return dirname(__DIR__, 2) . '/db/install.xml';
    }

    /**
     * Load the expected structure.
     *
     * @return \xmldb_table[] keyed by table name
     */
    public static function expected_tables(): array {
        $xmldbfile = new \xmldb_file(self::install_file());
        if (!$xmldbfile->loadXMLStructure()) {
            throw new \coding_exception('Cannot parse quizaccess_shield install.xml');
        }
        $tables = [];
        foreach ($xmldbfile->getStructure()->getTables() as $table) {
            $tables[$table->getName()] = $table;
        }
        return $tables;
    }

    /**
     * Name used for a renamed copy of a table (at most 28 characters).
     *
     * @param string $tablename
     * @return string
     */
    public static function renamed_name(string $tablename): string {
        return substr(self::RENAMED_PREFIX . str_replace('quizaccess_shield_', '', $tablename), 0, 28);
    }

    /**
     * Compare every table with install.xml and repair differences.
     *
     * @return string[] names of tables that were renamed
     */
    public static function reconcile(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $renamed = [];
        foreach (self::expected_tables() as $name => $table) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(self::install_file(), $name);
                continue;
            }
            $actual = array_keys($DB->get_columns($name, false));
            $expected = array_map(static fn(\xmldb_field $f): string => $f->getName(), $table->getFields());
            sort($actual);
            sort($expected);
            if ($actual === $expected) {
                continue;
            }
            $newname = self::renamed_name($name);
            if ($dbman->table_exists($newname)) {
                $dbman->drop_table(new \xmldb_table($newname));
            }
            $dbman->rename_table(new \xmldb_table($name), $newname);
            $dbman->install_one_table_from_xmldb_file(self::install_file(), $name);
            $renamed[] = $name;
        }
        if ($renamed) {
            set_config('oldtablessince', time(), 'quizaccess_shield');
        }
        return $renamed;
    }

    /**
     * Whether there are tables renamed by reconcile().
     *
     * @return bool
     */
    public static function has_renamed_tables(): bool {
        global $DB;
        $dbman = $DB->get_manager();
        foreach (array_keys(self::expected_tables()) as $name) {
            if ($dbman->table_exists(self::renamed_name($name))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Drop renamed tables when the retention period is over. They may hold data about students.
     *
     * @param int $cutoff drop them if they were renamed before this time
     * @return bool whether they were dropped
     */
    public static function drop_expired_tables(int $cutoff): bool {
        $since = (int)get_config('quizaccess_shield', 'oldtablessince');
        if (!$since || $since >= $cutoff) {
            return false;
        }
        self::drop_renamed_tables();
        unset_config('oldtablessince', 'quizaccess_shield');
        return true;
    }

    /**
     * Drop tables renamed by reconcile().
     *
     * @return void
     */
    public static function drop_renamed_tables(): void {
        global $DB;
        $dbman = $DB->get_manager();
        foreach (array_keys(self::expected_tables()) as $name) {
            $table = new \xmldb_table(self::renamed_name($name));
            if ($dbman->table_exists($table)) {
                $dbman->drop_table($table);
            }
        }
    }
}
