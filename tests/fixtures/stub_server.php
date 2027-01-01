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
 * A small web server on this computer for the tests of the signature feed. It gives the same answer to every request.
 *
 * It is started by the test, prints its port, and ends when the test closes its input.
 *
 * @package    quizaccess_shield
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing, moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli') {
    exit;
}
// A file with certificate and key, empty for a server without encryption, and the answer. PORT in it stands for the port.
[, $certificate, $answer] = $argv;
$server = stream_socket_server(
    ($certificate ? 'tls' : 'tcp') . '://127.0.0.1:0',
    $errno,
    $error,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    stream_context_create($certificate ? ['ssl' => ['local_cert' => $certificate]] : [])
);
$name = stream_socket_get_name($server, false);
$port = substr($name, strrpos($name, ':') + 1);
$answer = str_replace('PORT', $port, $answer);
echo "$port\n";
while (true) {
    $read = [$server, STDIN];
    $write = $except = null;
    if (!stream_select($read, $write, $except, 60) || in_array(STDIN, $read, true)) {
        exit;
    }
    $client = @stream_socket_accept($server, 5);
    if (!$client) {
        // For example a refused certificate.
        continue;
    }
    $length = 0;
    while (($line = fgets($client)) !== false && trim($line) !== '') {
        if (preg_match('/^Content-Length: (\d+)/i', $line, $found)) {
            $length = (int) $found[1];
        }
    }
    if ($length) {
        stream_get_contents($client, $length);
    }
    @fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nConnection: close\r\nContent-Length: " . strlen($answer)
        . "\r\n\r\n" . $answer);
    fclose($client);
}
