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
 * System report: Shield attempts of one quiz.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\action;
use core_reportbuilder\system_report;
use lang_string;
use moodle_url;
use pix_icon;
use quizaccess_shield\local\group_access;
use quizaccess_shield\reportbuilder\local\entities\shield_attempt;

/**
 * Attempts of one quiz with score, status and hint count. Sortable, filterable and downloadable.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempts extends system_report {
    /**
     * Set up the report.
     *
     * @return void
     */
    protected function initialise(): void {
        $entity = new shield_attempt();
        $alias = $entity->get_table_alias('quizaccess_shield_attempts');
        $this->set_main_table('quizaccess_shield_attempts', $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id, {$alias}.attemptid");

        // The browser sends the report parameters, so the quiz comes from the context that can_view() checks.
        $cm = get_coursemodule_from_id('quiz', $this->get_context()->instanceid, 0, false, MUST_EXIST);
        $this->add_base_condition_simple("{$alias}.quizid", (int)$cm->instance);
        [$groupsql, $groupparams] = group_access::sql($cm, "{$alias}.userid", database::generate_param_name('_'));
        $this->add_base_condition_sql($groupsql, $groupparams);
        // Teacher previews are not student evidence.
        $this->add_base_condition_sql("NOT EXISTS (SELECT 1 FROM {quiz_attempts} pqa
                                                    WHERE pqa.id = {$alias}.attemptid AND pqa.preview = 1)");

        $user = new user();
        $useralias = $user->get_table_alias('user');
        $this->add_entity($user->add_join("JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_columns_from_entities([
            'user:fullnamewithlink',
            'shield_attempt:status',
            'shield_attempt:riskscore',
            'shield_attempt:hints',
            'shield_attempt:heartbeatgaps',
            'shield_attempt:bypass',
            'shield_attempt:state',
            'shield_attempt:timecreated',
        ]);
        $this->set_initial_sort_column('shield_attempt:riskscore', SORT_DESC);
        $this->add_filters_from_entities(['user:fullname', 'shield_attempt:status', 'shield_attempt:riskscore']);

        $this->add_action(new action(
            new moodle_url(
                '/mod/quiz/accessrule/shield/report.php',
                ['id' => $cm->id, 'mode' => 'attempt', 'attempt' => ':attemptid']
            ),
            new pix_icon('i/search', ''),
            [],
            false,
            new lang_string('inspect', 'quizaccess_shield')
        ));
        $this->set_downloadable(true, get_string('reportfilename', 'quizaccess_shield'));
    }

    /**
     * Access check.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return $this->get_context() instanceof \context_module
            && has_capability('quizaccess/shield:viewreports', $this->get_context());
    }
}
