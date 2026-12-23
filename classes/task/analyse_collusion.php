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
 * Scheduled task: cohort analysis.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\task;

use quizaccess_shield\event\collusion_analysed;
use quizaccess_shield\local\collusion_analyzer;
use quizaccess_shield\local\config;

/**
 * Runs the cohort analysis for Shield quizzes with newly finished attempts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyse_collusion extends \core\task\scheduled_task {
    /** Quizzes handled per run. */
    private const QUIZZES_PER_RUN = 20;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskanalysecollusion', 'quizaccess_shield');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        if (!config::enabled()) {
            return;
        }
        $sql = "SELECT s.id, s.quizid, MAX(qa.timefinish) AS lastfinish
                  FROM {quizaccess_shield_settings} s
                  JOIN {quiz_attempts} qa ON qa.quiz = s.quizid AND qa.state = :finished AND qa.preview = 0
                 WHERE s.enabled = 1 AND qa.timefinish > s.collusionrun
              GROUP BY s.id, s.quizid
              ORDER BY MAX(qa.timefinish) ASC";
        $quizzes = $DB->get_records_sql($sql, ['finished' => 'finished'], 0, self::QUIZZES_PER_RUN);
        foreach ($quizzes as $item) {
            $start = microtime(true);
            $result = collusion_analyzer::analyse((int)$item->quizid);
            $DB->set_field('quizaccess_shield_settings', 'collusionrun', (int)$item->lastfinish, ['id' => $item->id]);
            \cache::make('quizaccess_shield', 'quizsettings')->delete((int)$item->quizid);
            mtrace(sprintf(
                'quizaccess_shield: quiz %d, %d attempt(s), %d pair(s), %.2fs.',
                $item->quizid,
                $result['attempts'],
                count($result['pairs']),
                microtime(true) - $start
            ));
            $cm = get_coursemodule_from_instance('quiz', $item->quizid, 0, false, IGNORE_MISSING);
            if ($cm) {
                collusion_analysed::fire(\context_module::instance($cm->id), collusion_analysed::automatic([
                    'attempts' => $result['attempts'],
                    'pairs' => count($result['pairs']),
                ]));
            }
        }
    }
}
