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
 * Tests for the signature registry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield;

use quizaccess_shield\local\signature_registry;

/**
 * Tests for registry parsing and merging.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\signature_registry
 */
final class signature_registry_test extends \advanced_testcase {
    /**
     * Valid entries are kept, invalid ones reported.
     */
    public function test_parse(): void {
        $this->resetAfterTest();
        $errors = [];
        $parsed = signature_registry::parse(json_encode([
            'extensions' => [
                ['name' => 'Solver', 'browser' => 'chromium', 'id' => str_repeat('c', 32), 'probe' => 'img/icon.png'],
                ['name' => 'Bad id', 'browser' => 'chromium', 'id' => 'xyz'],
                ['name' => 'Bad probe', 'browser' => 'chromium', 'id' => str_repeat('d', 32), 'probe' => '../secret'],
            ],
            'selectors' => ['#solver-root', '<script>'],
        ]), $errors);
        $this->assertCount(2, $parsed['extensions']);
        $this->assertSame('', $parsed['extensions'][1]['probe']);
        $this->assertSame(['#solver-root'], $parsed['selectors']);
        $this->assertCount(3, $errors);
        signature_registry::parse('{not json', $errors);
        $this->assertCount(4, $errors);
    }

    /**
     * Local setting and feed are merged; probes list only chromium entries with a path.
     */
    public function test_merge_and_probes(): void {
        $this->resetAfterTest();
        set_config(
            'signatures',
            json_encode(['extensions' => [['id' => str_repeat('e', 32), 'probe' => 'a.png']]]),
            'quizaccess_shield'
        );
        set_config('feedsignatures', json_encode(['extensions' => [['id' => str_repeat('f', 32)]],
            'selectors' => ['.x']]), 'quizaccess_shield');
        signature_registry::purge();
        $this->assertCount(2, signature_registry::get()['extensions']);
        $this->assertSame([['id' => str_repeat('e', 32), 'path' => 'a.png']], signature_registry::probes());
        $this->assertNotNull(signature_registry::find(strtoupper(str_repeat('f', 32))));
    }

    /**
     * Feed URLs must be https.
     */
    public function test_feed_url(): void {
        $this->resetAfterTest();
        $this->assertFalse(signature_registry::sync_feed('http://example.com/feed.json')['ok']);
    }
}
