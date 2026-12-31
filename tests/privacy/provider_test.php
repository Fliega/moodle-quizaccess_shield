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
 * Tests for the privacy provider.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../test_helper.php');

/**
 * Tests for the privacy provider.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\privacy\provider
 */
final class provider_test extends provider_testcase {
    use \quizaccess_shield\test_helper;

    /**
     * Contexts, users, export and deletion for one user, including collusion references.
     */
    public function test_full_cycle(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, , $context] = $this->create_shield_quiz();
        [$alice, $a1] = $this->start_attempt($course, $quiz);
        [$bob, $a2] = $this->start_attempt($course, $quiz);
        \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$a1->id, (int)$alice->id);
        \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$a2->id, (int)$bob->id);
        $generator = $this->getDataGenerator()->get_plugin_generator('quizaccess_shield');
        $generator->create_event((int)$a1->id, 'copy', ['chars' => 10]);
        $generator->create_event((int)$a2->id, 'peer_collusion', ['partnerattemptid' => (int)$a1->id,
            'partneruserid' => (int)$alice->id, 'shared' => 4]);

        $contexts = provider::get_contexts_for_userid((int)$alice->id)->get_contextids();
        $this->assertEquals([$context->id], array_values($contexts));

        $userlist = new userlist($context, 'quizaccess_shield');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$alice->id, $bob->id], $userlist->get_userids());

        $approved = new approved_contextlist($alice, 'quizaccess_shield', [$context->id]);
        provider::export_user_data($approved);
        $this->assertTrue(writer::with_context($context)->has_any_data());

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('quizaccess_shield_attempts', ['userid' => $alice->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_events', ['attemptid' => $a1->id]));
        // Bob's record stays, but the reference to Alice is gone.
        $this->assertTrue($DB->record_exists('quizaccess_shield_attempts', ['userid' => $bob->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_events', ['eventtype' => 'peer_collusion']));

        provider::delete_data_for_users(new approved_userlist($context, 'quizaccess_shield', [$bob->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_shield_attempts'));
    }

    /**
     * Deleting a whole context.
     */
    public function test_delete_context(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, , $context] = $this->create_shield_quiz();
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('quizaccess_shield_attempts'));
    }

    /**
     * An export does not name the other student of a collusion finding, and deleting that student removes the finding.
     */
    public function test_collusion_partner(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, , $context] = $this->create_shield_quiz();
        [$alice, $a1] = $this->start_attempt($course, $quiz);
        $bob = $this->getDataGenerator()->create_user(['firstname' => 'Priya', 'lastname' => 'Nair']);
        [, $a2] = $this->start_attempt($course, $quiz, $bob);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$a1->id, (int)$alice->id);
        \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$a2->id, (int)$bob->id);
        $this->getDataGenerator()->get_plugin_generator('quizaccess_shield')->create_event(
            (int)$a1->id,
            'peer_collusion',
            ['partnerattemptid' => (int)$a2->id, 'partneruserid' => (int)$bob->id, 'shared' => 4]
        );
        \quizaccess_shield\local\risk_scorer::rescore($row, 2);
        $this->assertGreaterThan(0, (int)$DB->get_field('quizaccess_shield_attempts', 'riskscore', ['id' => $row->id]));

        provider::export_user_data(new approved_contextlist($alice, 'quizaccess_shield', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'quizaccess_shield'),
            get_string('attempt', 'quizaccess_shield') . ' ' . $a1->id]);
        $this->assertCount(1, $data->hints);
        $this->assertStringNotContainsString('Nair', json_encode($data));
        $this->assertSame(['shared' => 4], $data->events[0]['evidence']);

        provider::delete_data_for_user(new approved_contextlist($bob, 'quizaccess_shield', [$context->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_events', ['attemptid' => $a1->id]));
        $this->assertFalse($DB->record_exists('quizaccess_shield_hints', ['attemptid' => $a1->id]));
        $this->assertEquals(0, $DB->get_field('quizaccess_shield_attempts', 'riskscore', ['id' => $row->id]));
    }

    /**
     * A student whose own records are gone is still found when the finding about another student names this one.
     */
    public function test_named_by_others_only(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $quiz, , $context] = $this->create_shield_quiz();
        [$alice, $a1] = $this->start_attempt($course, $quiz);
        $row = \quizaccess_shield\local\attempt_manager::ensure((int)$quiz->id, (int)$a1->id, (int)$alice->id);
        $bob = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->get_plugin_generator('quizaccess_shield')->create_event(
            (int)$a1->id,
            'peer_collusion',
            ['partnerattemptid' => 77, 'partneruserid' => (int)$bob->id, 'shared' => 4]
        );
        \quizaccess_shield\local\risk_scorer::rescore($row, 2);

        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$bob->id)->get_contextids());
        $userlist = new userlist($context, 'quizaccess_shield');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$alice->id, $bob->id], $userlist->get_userids());

        provider::delete_data_for_user(new approved_contextlist($bob, 'quizaccess_shield', [$context->id]));
        $this->assertSame([], provider::get_contexts_for_userid((int)$bob->id)->get_contextids());
        $this->assertSame(0, $DB->count_records('quizaccess_shield_hints'));
        $this->assertTrue($DB->record_exists('quizaccess_shield_attempts', ['userid' => $alice->id]));
    }
}
