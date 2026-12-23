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
 * Tests for events.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/test_helper.php');

/**
 * Tests that actions fire their events with the right data.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\event\attempt_status_changed
 * @covers     \quizaccess_shield\event\disclosure_accepted
 * @covers     \quizaccess_shield\event\logs_pruned
 */
final class events_test extends \advanced_testcase {
    use test_helper;

    /**
     * Status changes are automatic and name the student as related user.
     */
    public function test_status_changed(): void {
        $this->resetAfterTest();
        [$course, $quiz, , $context] = $this->create_shield_quiz();
        [$user, $attempt] = $this->start_attempt($course, $quiz);
        $row = local\attempt_manager::ensure((int)$quiz->id, (int)$attempt->id, (int)$user->id);
        $this->getDataGenerator()->get_plugin_generator('quizaccess_shield')
            ->create_event((int)$attempt->id, 'webdriver');
        $sink = $this->redirectEvents();
        local\risk_scorer::rescore($row, 2);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($e) => $e instanceof event\attempt_status_changed
        ));
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertSame($context->id, $event->get_context()->id);
        $this->assertEquals(0, $event->userid);
        $this->assertEquals($user->id, $event->relateduserid);
        $this->assertSame('flagged', $event->other['newstatus']);
        $this->assertTrue($event->other['automatic']);
        $this->assertNotEmpty($event->get_description());
        $this->assertInstanceOf(\moodle_url::class, $event->get_url());
        $this->assertNotEmpty($event::get_name());
    }

    /**
     * Every event class has a name string and a URL.
     */
    public function test_all_events_describe_themselves(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $samples = [
            event\signatures_synced::class => event\base::automatic(['extensions' => 1, 'selectors' => 0, 'result' => 'ok']),
            event\logs_pruned::class => event\base::automatic(['days' => 180, 'attempts' => 3]),
            event\leak_decoded::class => ['other' => ['found' => 2]],
        ];
        foreach ($samples as $class => $data) {
            $sink = $this->redirectEvents();
            $class::fire($context, $data);
            $event = $sink->get_events()[0];
            $this->assertInstanceOf($class, $event);
            $this->assertNotEmpty($event->get_description());
            $this->assertNotEmpty($event::get_name());
            $this->assertInstanceOf(\moodle_url::class, $event->get_url());
            $sink->close();
        }
    }
}
