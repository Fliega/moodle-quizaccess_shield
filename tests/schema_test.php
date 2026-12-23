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
 * Tests that installed tables match install.xml.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\schema_guard;

/**
 * Installed columns equal install.xml; the guard renames and recreates a drifted table.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\schema_guard
 */
final class schema_test extends \advanced_testcase {
    /**
     * Columns match.
     */
    public function test_columns_match(): void {
        global $DB;
        foreach (schema_guard::expected_tables() as $name => $table) {
            $expected = array_map(static fn($f) => $f->getName(), $table->getFields());
            $actual = array_keys($DB->get_columns($name, false));
            sort($expected);
            sort($actual);
            $this->assertSame($expected, $actual, $name);
            $this->assertLessThanOrEqual(28, strlen($name));
        }
    }

    /**
     * A table with other columns is renamed and created again.
     */
    public function test_reconcile(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('quizaccess_shield_hints');
        $field = new \xmldb_field('legacyfield', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $dbman->add_field($table, $field);
        $this->assertSame(['quizaccess_shield_hints'], schema_guard::reconcile());
        $this->assertTrue($dbman->table_exists(schema_guard::renamed_name('quizaccess_shield_hints')));
        $this->assertArrayNotHasKey('legacyfield', $DB->get_columns('quizaccess_shield_hints', false));
        schema_guard::drop_renamed_tables();
        $this->assertFalse($dbman->table_exists(schema_guard::renamed_name('quizaccess_shield_hints')));
    }

    /**
     * Renamed tables may hold personal data, so they are dropped when the retention period is over.
     */
    public function test_renamed_tables_expire(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $field = new \xmldb_field('legacyfield', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $dbman->add_field(new \xmldb_table('quizaccess_shield_hints'), $field);
        $this->assertFalse(schema_guard::has_renamed_tables());
        schema_guard::reconcile();
        $this->assertTrue(schema_guard::has_renamed_tables());
        $this->assertFalse(schema_guard::drop_expired_tables(time() - DAYSECS));
        $this->assertTrue(schema_guard::has_renamed_tables());
        $this->assertTrue(schema_guard::drop_expired_tables(time() + DAYSECS));
        $this->assertFalse(schema_guard::has_renamed_tables());
    }
}
