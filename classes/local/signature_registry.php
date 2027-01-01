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
 * Extension signature registry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Signature registry: known solver extensions and DOM selectors of injected widgets.
 *
 * Sources: the local JSON admin setting and an optional institutional feed (synced by a scheduled task).
 * The plugin ships with an empty registry on purpose; institutions maintain their own list.
 *
 * Format:
 * {"extensions": [{"name": "...", "browser": "chromium", "id": "<32 letters a-p>", "probe": "path/in/extension.png"}],
 *  "selectors": ["#some-injected-root", "[data-some-widget]"]}
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signature_registry {
    /** Max size of a feed or setting in bytes. */
    public const MAX_BYTES = 262144;
    /** Max number of extensions kept. */
    public const MAX_EXTENSIONS = 300;
    /** Max number of selectors kept. */
    public const MAX_SELECTORS = 60;

    /**
     * Parse and validate registry JSON.
     *
     * @param string $json
     * @param string[] $errors validation messages (language strings), filled by reference
     * @return array ['extensions' => array, 'selectors' => string[]]
     */
    public static function parse(string $json, array &$errors = []): array {
        $result = ['extensions' => [], 'selectors' => []];
        $json = trim($json);
        if ($json === '') {
            return $result;
        }
        if (strlen($json) > self::MAX_BYTES) {
            $errors[] = get_string('sigerror_size', 'quizaccess_shield');
            return $result;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            $errors[] = get_string('sigerror_json', 'quizaccess_shield', json_last_error_msg());
            return $result;
        }
        foreach (array_slice((array)($data['extensions'] ?? []), 0, self::MAX_EXTENSIONS) as $i => $ext) {
            if (!is_array($ext)) {
                $errors[] = get_string('sigerror_entry', 'quizaccess_shield', $i + 1);
                continue;
            }
            $id = strtolower(trim((string)($ext['id'] ?? '')));
            $browser = (string)($ext['browser'] ?? 'chromium');
            $probe = trim((string)($ext['probe'] ?? ''), '/ ');
            $valid = ($browser === 'chromium' && preg_match('/^[a-p]{32}$/', $id))
                || ($browser === 'firefox' && preg_match('/^[a-z0-9@._\-{}]{3,80}$/', $id));
            if (!$valid) {
                $errors[] = get_string('sigerror_id', 'quizaccess_shield', $i + 1);
                continue;
            }
            if ($probe !== '' && (!preg_match('#^[A-Za-z0-9_\-./]{1,120}$#', $probe) || str_contains($probe, '..'))) {
                $errors[] = get_string('sigerror_probe', 'quizaccess_shield', $i + 1);
                $probe = '';
            }
            $result['extensions'][$id] = [
                'id' => $id,
                'name' => \core_text::substr(clean_param((string)($ext['name'] ?? $id), PARAM_TEXT), 0, 80),
                'browser' => $browser,
                'probe' => $probe,
            ];
        }
        foreach (array_slice((array)($data['selectors'] ?? []), 0, self::MAX_SELECTORS) as $i => $selector) {
            $selector = trim((string)$selector);
            $allowed = '/^[A-Za-z0-9_\-\[\]="\'#.\s:>*^$|~(),]+$/';
            if ($selector === '' || strlen($selector) > 120 || !preg_match($allowed, $selector)) {
                $errors[] = get_string('sigerror_selector', 'quizaccess_shield', $i + 1);
                continue;
            }
            $result['selectors'][] = $selector;
        }
        $result['extensions'] = array_values($result['extensions']);
        $result['selectors'] = array_values(array_unique($result['selectors']));
        return $result;
    }

    /**
     * Merged registry (local setting plus feed), cached.
     *
     * @return array ['extensions' => array keyed by id, 'selectors' => string[]]
     */
    public static function get(): array {
        $cache = \cache::make('quizaccess_shield', 'signatures');
        $merged = $cache->get('merged');
        if ($merged !== false) {
            return $merged;
        }
        $merged = ['extensions' => [], 'selectors' => []];
        foreach (['signatures', 'feedsignatures'] as $name) {
            $parsed = self::parse((string)get_config('quizaccess_shield', $name));
            foreach ($parsed['extensions'] as $ext) {
                $merged['extensions'][$ext['id']] = $merged['extensions'][$ext['id']] ?? $ext;
            }
            $merged['selectors'] = array_values(array_unique(array_merge($merged['selectors'], $parsed['selectors'])));
        }
        $cache->set('merged', $merged);
        return $merged;
    }

    /**
     * Drop the cached registry.
     *
     * @return void
     */
    public static function purge(): void {
        \cache::make('quizaccess_shield', 'signatures')->purge();
    }

    /**
     * Registry entry for an extension id.
     *
     * @param string $id
     * @return array|null
     */
    public static function find(string $id): ?array {
        return self::get()['extensions'][strtolower($id)] ?? null;
    }

    /**
     * Probes the browser may run: chromium extensions with a probe path.
     *
     * @return array[] list of ['id' => string, 'path' => string]
     */
    public static function probes(): array {
        $probes = [];
        foreach (self::get()['extensions'] as $ext) {
            if ($ext['browser'] === 'chromium' && $ext['probe'] !== '') {
                $probes[] = ['id' => $ext['id'], 'path' => $ext['probe']];
            }
        }
        return array_slice($probes, 0, 40);
    }

    /**
     * Fetch the institutional feed.
     *
     * @param string $url https URL
     * @return array ['ok' => bool, 'extensions' => int, 'selectors' => int, 'error' => string]
     */
    public static function sync_feed(string $url): array {
        if (!preg_match('#^https://#i', $url) || clean_param($url, PARAM_URL) !== $url) {
            return ['ok' => false, 'extensions' => 0, 'selectors' => 0,
                'error' => get_string('feederror_url', 'quizaccess_shield')];
        }
        // Uses core's curl wrapper so that admin-blocked hosts and ports apply.
        $curl = new \curl(['ignoresecurity' => false]);
        $curl->setopt([
            'CURLOPT_TIMEOUT' => 15,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_MAXFILESIZE' => self::MAX_BYTES,
            // Moodle does not check certificates by itself. With a list of somebody else, honest students would get findings.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ]);
        $body = $curl->get($url);
        $info = $curl->get_info();
        if ($curl->get_errno() || (int)($info['http_code'] ?? 0) !== 200 || !is_string($body)) {
            $code = $curl->get_errno() ? $curl->error : (string)($info['http_code'] ?? '');
            return ['ok' => false, 'extensions' => 0, 'selectors' => 0,
                'error' => get_string('feederror_http', 'quizaccess_shield', s($code))];
        }
        $errors = [];
        $parsed = self::parse($body, $errors);
        if (!$parsed['extensions'] && !$parsed['selectors'] && $errors) {
            return ['ok' => false, 'extensions' => 0, 'selectors' => 0, 'error' => reset($errors)];
        }
        set_config('feedsignatures', json_encode($parsed), 'quizaccess_shield');
        set_config('feedsynced', time(), 'quizaccess_shield');
        self::purge();
        return ['ok' => true, 'extensions' => count($parsed['extensions']), 'selectors' => count($parsed['selectors']),
            'error' => ''];
    }
}
