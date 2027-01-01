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

namespace quizaccess_shield;

use quizaccess_shield\local\signature_registry;

/**
 * A signature feed whose certificate nobody vouches for. Its server runs on this computer.
 *
 * @package    quizaccess_shield
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_shield\local\signature_registry
 */
final class feed_certificate_test extends \advanced_testcase {
    /** @var resource|null The server. */
    private $process = null;
    /** @var array Its input and output. */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filelib.php');
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        global $CFG;
        @unlink("$CFG->dataroot/moodleorgca.crt");
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Start a server with a certificate that it has signed itself.
     *
     * @param string $answer What it answers. PORT stands for its port.
     * @return string Host and port.
     */
    private function start(string $answer): string {
        $file = $this->certificate_file();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate . $private);
        $command = [PHP_BINARY, __DIR__ . '/fixtures/stub_server.php', $file, $answer];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return '127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * File with the certificate of the server.
     *
     * @return string
     */
    private function certificate_file(): string {
        return make_temp_directory('quizaccess_shield') . '/server.pem';
    }

    /**
     * Make the certificate known to Moodle, which looks for more authorities in this file.
     */
    private function trust(): void {
        global $CFG;
        copy($this->certificate_file(), "$CFG->dataroot/moodleorgca.crt");
    }

    /**
     * A list from a server that is not trusted does not replace the last one.
     */
    public function test_unknown_certificate(): void {
        set_config('feedsignatures', '{"extensions": [], "selectors": [".known"]}', 'quizaccess_shield');
        signature_registry::purge();
        $url = 'https://' . $this->start('{"extensions": [], "selectors": [".new"]}') . '/feed.json';
        $result = signature_registry::sync_feed($url);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('certificate', $result['error']);
        $this->assertSame(['.known'], signature_registry::get()['selectors']);
        $this->trust();
        $this->assertTrue(signature_registry::sync_feed($url)['ok']);
        $this->assertSame(['.new'], signature_registry::get()['selectors']);
    }
}
