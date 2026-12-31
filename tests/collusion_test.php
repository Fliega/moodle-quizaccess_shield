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
 * Tests for the comparison of finished attempts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/test_helper.php');

/**
 * Tests for the comparison of finished attempts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\collusion_analyzer
 * @covers     \quizaccess_shield\task\analyse_collusion
 * @covers     \quizaccess_shield\task\cleanup_logs
 */
final class collusion_test extends \advanced_testcase {
    use test_helper;

    /** Right answers of the questions. */
    private const RIGHT = ['Paris', 'Rome', 'Madrid', 'Lisbon', 'Vienna'];

    /**
     * Quiz with five short answer questions about capitals and an optional essay.
     *
     * @param int $essays number of essays after the questions
     * @return array [course, quiz]
     */
    private function create_capitals_quiz(int $essays = 0): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'attempts' => 0]);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        foreach (self::RIGHT as $capital) {
            $question = $questions->create_question('shortanswer', null, ['category' => $category->id,
                'answer' => [$capital], 'fraction' => ['1.0'], 'feedback' => [['text' => '', 'format' => FORMAT_HTML]]]);
            quiz_add_quiz_question($question->id, $quiz);
        }
        for ($i = 0; $i < $essays; $i++) {
            quiz_add_quiz_question($questions->create_question('essay', 'plain', ['category' => $category->id])->id, $quiz);
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $generator->get_plugin_generator('quizaccess_shield')->enable_for_quiz((int)$quiz->id);
        return [$course, $quiz];
    }

    /**
     * Let a student answer the quiz and hand it in.
     *
     * @param \stdClass $course
     * @param \stdClass $quiz
     * @param string[] $answers
     * @param int $time time of the submission
     * @param \stdClass|null $user
     * @param int $number number of the attempt
     * @return \stdClass attempt
     */
    private function hand_in(
        \stdClass $course,
        \stdClass $quiz,
        array $answers,
        int $time,
        ?\stdClass $user = null,
        int $number = 1
    ): \stdClass {
        global $DB;
        [, $attempt] = $this->start_attempt($course, $quiz, $user, $number);
        $actions = [];
        foreach ($answers as $i => $answer) {
            $actions[$i + 1] = ['answer' => $answer] + ($i < count(self::RIGHT) ? [] : ['answerformat' => FORMAT_PLAIN]);
        }
        \mod_quiz\quiz_attempt::create($attempt->id)->process_submitted_actions($time, false, $actions);
        $this->finish_attempt((int)$attempt->id, $time);
        return $DB->get_record('quiz_attempts', ['id' => $attempt->id], '*', MUST_EXIST);
    }

    /**
     * Codes of the findings of an attempt.
     *
     * @param \stdClass $attempt
     * @return string[]
     */
    private function findings(\stdClass $attempt): array {
        global $DB;
        return array_values($DB->get_records_menu('quizaccess_shield_hints', ['attemptid' => $attempt->id], 'id', 'id, hintcode'));
    }

    /**
     * Two students with the same three rare mistakes at the same time are a pair. Others are not touched.
     */
    public function test_same_rare_mistakes(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $time = time() - HOURSECS;
        $anna = $this->hand_in($course, $quiz, ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'], $time);
        // Upper and lower case do not matter.
        $ben = $this->hand_in($course, $quiz, ['bern', 'OSLO', 'riga', 'Lisbon', 'Vienna'], $time + 60);
        // One student without mistakes, one with other mistakes.
        $cleo = $this->hand_in($course, $quiz, self::RIGHT, $time + 30);
        $dan = $this->hand_in($course, $quiz, ['Bonn', 'Kyiv', 'Sofia', 'Lisbon', 'Vienna'], $time + 40);

        $result = local\collusion_analyzer::analyse((int)$quiz->id);
        $this->assertSame(4, $result['attempts']);
        $this->assertSame(
            [['a' => (int)$anna->id, 'b' => (int)$ben->id, 'shared' => 3, 'delta' => 60, 'subnet' => false]],
            $result['pairs']
        );
        $this->assertSame(['peer_collusion'], $this->findings($anna));
        $this->assertSame(['peer_collusion'], $this->findings($ben));
        $this->assertSame([], $this->findings($cleo));
        $this->assertSame([], $this->findings($dan));

        // A second run finds the same pair and does not count it twice.
        local\collusion_analyzer::analyse((int)$quiz->id);
        $this->assertSame(2, $DB->count_records('quizaccess_shield_events', ['eventtype' => 'peer_collusion']));
    }

    /**
     * Without a common network, mistakes shared by people who finished hours apart say nothing.
     */
    public function test_long_after_each_other(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $answers = ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'];
        $this->hand_in($course, $quiz, $answers, time() - 3 * HOURSECS);
        $this->hand_in($course, $quiz, $answers, time() - HOURSECS);
        $this->assertSame([], local\collusion_analyzer::analyse((int)$quiz->id)['pairs']);
    }

    /**
     * A mistake that many make is a good distractor and no sign of copying.
     */
    public function test_popular_mistakes(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        for ($i = 0; $i < 4; $i++) {
            $this->hand_in($course, $quiz, ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'], time() - HOURSECS + $i);
        }
        $this->assertSame([], local\collusion_analyzer::analyse((int)$quiz->id)['pairs']);
    }

    /**
     * A student who makes the same mistakes in two attempts did not copy from anybody.
     */
    public function test_two_attempts_of_one_student(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $student = $this->getDataGenerator()->create_user();
        $answers = ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'];
        $first = $this->hand_in($course, $quiz, $answers, time() - 200, $student);
        $second = $this->hand_in($course, $quiz, $answers, time() - 100, $student, 2);
        $this->assertSame([], local\collusion_analyzer::analyse((int)$quiz->id)['pairs']);
        $this->assertSame([], $this->findings($first));
        $this->assertSame([], $this->findings($second));
    }

    /**
     * Findings of earlier versions that name the student as the own partner disappear, together with their score.
     */
    public function test_old_findings_about_oneself_are_removed(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $rows = [];
        foreach ([1, 2] as $i) {
            [$user, $attempt] = $this->start_attempt($course, $quiz);
            $rows[$i] = local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        foreach ([1 => $rows[1]->userid, 2 => $rows[1]->userid] as $i => $partner) {
            $generator->create_event($rows[$i]->attemptid, 'peer_collusion', ['partnerattemptid' => 5, 'partneruserid' => $partner,
                'shared' => 3, 'delta' => 9, 'subnet' => false]);
            local\risk_scorer::rescore($rows[$i], 2);
        }
        $this->assertGreaterThan(0, (int)$DB->get_field('quizaccess_shield_attempts', 'riskscore', ['id' => $rows[1]->id]));

        $this->expectOutputRegex('/removed 0 expired/');
        (new task\cleanup_logs())->execute();
        $this->assertSame(0, (int)$DB->get_field('quizaccess_shield_attempts', 'riskscore', ['id' => $rows[1]->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_hints', ['attemptid' => $rows[1]->attemptid]));
        // The finding about another student stays.
        $this->assertGreaterThan(0, (int)$DB->get_field('quizaccess_shield_attempts', 'riskscore', ['id' => $rows[2]->id]));
    }

    /**
     * With random questions, the same word in the same place can be the answer to another question.
     */
    public function test_other_question_in_the_same_slot(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $answers = ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'];
        $this->hand_in($course, $quiz, $answers, time() - 200);
        $second = $this->hand_in($course, $quiz, $answers, time() - 100);
        // The second student drew other questions for the first three places.
        $sql = 'UPDATE {question_attempts} SET questionid = questionid + 100000 WHERE questionusageid = ? AND slot <= 3';
        $DB->execute($sql, [$second->uniqueid]);
        $this->assertSame([], local\collusion_analyzer::analyse((int)$quiz->id)['pairs']);
    }

    /**
     * Essays have no right answer. They are no mistakes and do not hide the mistakes two students share.
     */
    public function test_essays_are_no_mistakes(): void {
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz(3);
        $answers = ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'];
        $this->hand_in($course, $quiz, [...$answers, 'I think so.', 'My reason is A.', 'No.'], time() - 200);
        $this->hand_in($course, $quiz, [...$answers, 'Certainly.', 'Because of B.', 'Yes.'], time() - 100);
        $pairs = local\collusion_analyzer::analyse((int)$quiz->id)['pairs'];
        $this->assertCount(1, $pairs);
        $this->assertSame(3, $pairs[0]['shared']);
    }

    /**
     * The task looks at each quiz once and again only after somebody else has handed in.
     */
    public function test_task_runs_after_new_submissions_only(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz] = $this->create_capitals_quiz();
        $answers = ['Bern', 'Oslo', 'Riga', 'Lisbon', 'Vienna'];
        $this->hand_in($course, $quiz, $answers, time() - 200);
        $this->hand_in($course, $quiz, $answers, time() - 100);
        $task = new task\analyse_collusion();
        ob_start();
        $task->execute();
        $first = ob_get_clean();
        ob_start();
        $task->execute();
        $second = ob_get_clean();
        $this->hand_in($course, $quiz, self::RIGHT, time() - 50);
        ob_start();
        $task->execute();
        $third = ob_get_clean();
        $this->assertStringContainsString('2 attempt(s), 1 pair(s)', $first);
        $this->assertSame('', $second);
        $this->assertStringContainsString('3 attempt(s), 1 pair(s)', $third);

        // Switched off for the site means switched off here, too.
        $DB->set_field('quizaccess_shield_settings', 'collusionrun', 0);
        set_config('enabled', 0, 'quizaccess_shield');
        ob_start();
        $task->execute();
        $this->assertSame('', ob_get_clean());
    }
}
