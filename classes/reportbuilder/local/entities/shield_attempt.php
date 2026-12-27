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
 * Report builder entity for Shield attempts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Shield attempt entity: score, status, heartbeat and hint counts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shield_attempt extends base {
    /**
     * Tables used by the entity.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return ['quizaccess_shield_attempts', 'quiz_attempts'];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entityattempt', 'quizaccess_shield');
    }

    /**
     * Columns and filters.
     *
     * @return base
     */
    public function initialise(): base {
        foreach ($this->get_all_columns() as $column) {
            $this->add_column($column);
        }
        foreach ($this->get_all_filters() as $filter) {
            $this->add_filter($filter)->add_condition($filter);
        }
        return $this;
    }

    /**
     * Status options.
     *
     * @return array
     */
    public static function status_options(): array {
        return [
            'clean' => get_string('status_clean', 'quizaccess_shield'),
            'review' => get_string('status_review', 'quizaccess_shield'),
            'flagged' => get_string('status_flagged', 'quizaccess_shield'),
        ];
    }

    /**
     * Columns.
     *
     * @return column[]
     */
    protected function get_all_columns(): array {
        $alias = $this->get_table_alias('quizaccess_shield_attempts');
        $qaalias = $this->get_table_alias('quiz_attempts');
        $name = $this->get_entity_name();
        $columns = [];

        $columns[] = (new column('riskscore', new lang_string('riskscore', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.riskscore")
            ->set_is_sortable(true);

        $columns[] = (new column('status', new lang_string('status', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$alias}.status")
            ->set_is_sortable(true)
            ->add_callback(static function ($value): string {
                $options = self::status_options();
                $class = ['clean' => 'text-bg-success', 'review' => 'text-bg-warning', 'flagged' => 'text-bg-danger'];
                $label = $options[$value] ?? s((string)$value);
                return \html_writer::span($label, 'badge qsh-badge ' . ($class[$value] ?? 'text-bg-secondary'));
            });

        $columns[] = (new column('heartbeatgaps', new lang_string('heartbeatgaps', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.heartbeatgaps")
            ->set_is_sortable(true);

        $columns[] = (new column('bypass', new lang_string('bypasscolumn', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_BOOLEAN)
            ->add_field("{$alias}.bypass")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'boolean_as_text']);

        $columns[] = (new column('hints', new lang_string('hintcount', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            // Report builder requires an alias for any field that is not a plain column.
            ->add_field(
                "(SELECT COUNT(1) FROM {quizaccess_shield_hints} qshh WHERE qshh.attemptid = {$alias}.attemptid)",
                'hintcount'
            )
            ->set_is_sortable(true);

        $columns[] = (new column('state', new lang_string('attemptstate', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->add_join("JOIN {quiz_attempts} {$qaalias} ON {$qaalias}.id = {$alias}.attemptid")
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$qaalias}.state")
            ->set_is_sortable(true)
            ->add_callback(static fn($value): string => $value ? get_string('state' . $value, 'quiz') : '');

        $columns[] = (new column('timecreated', new lang_string('attemptstarted', 'quizaccess_shield'), $name))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$alias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        return $columns;
    }

    /**
     * Filters.
     *
     * @return filter[]
     */
    protected function get_all_filters(): array {
        $alias = $this->get_table_alias('quizaccess_shield_attempts');
        $name = $this->get_entity_name();
        return [
            (new filter(select::class, 'status', new lang_string('status', 'quizaccess_shield'), $name, "{$alias}.status"))
                ->add_joins($this->get_joins())
                ->set_options(self::status_options()),
            (new filter(
                number::class,
                'riskscore',
                new lang_string('riskscore', 'quizaccess_shield'),
                $name,
                "{$alias}.riskscore"
            ))
                ->add_joins($this->get_joins()),
        ];
    }
}
