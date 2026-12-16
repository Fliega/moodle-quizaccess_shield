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
 * Signal registry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

/**
 * Registry of findings (scored signals) and the raw client event types the server accepts.
 *
 * Weights are defaults; admins can override them. A finding contributes weight * min(count, maxcount)
 * to the attempt score, so one noisy signal cannot run away on its own.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class signals {
    /** Severity levels used by hints. */
    public const SEVERITY_INFO = 'info';
    /** Severity levels used by hints. */
    public const SEVERITY_WARNING = 'warning';
    /** Severity levels used by hints. */
    public const SEVERITY_CRITICAL = 'critical';

    /**
     * Findings: default weight, max counted occurrences, severity, context-only flag.
     * Context-only findings never move an attempt out of "clean" on their own.
     */
    public const FINDINGS = [
        'shadow_dom_ext' => ['weight' => 100, 'max' => 1, 'severity' => 'critical', 'context' => false],
        'war_probe_hit' => ['weight' => 100, 'max' => 1, 'severity' => 'critical', 'context' => false],
        'webdriver' => ['weight' => 100, 'max' => 1, 'severity' => 'critical', 'context' => false],
        'decoy_option_selected' => ['weight' => 100, 'max' => 1, 'severity' => 'critical', 'context' => false],
        'copy_blur_paste_cycle' => ['weight' => 85, 'max' => 2, 'severity' => 'critical', 'context' => false],
        'honeypot_copied' => ['weight' => 80, 'max' => 1, 'severity' => 'warning', 'context' => false],
        'prompt_echo_paste' => ['weight' => 70, 'max' => 2, 'severity' => 'critical', 'context' => false],
        'untrusted_input' => ['weight' => 55, 'max' => 2, 'severity' => 'warning', 'context' => false],
        'bulk_paste' => ['weight' => 50, 'max' => 2, 'severity' => 'warning', 'context' => false],
        'injected_ui' => ['weight' => 45, 'max' => 1, 'severity' => 'warning', 'context' => false],
        'heartbeat_gap' => ['weight' => 40, 'max' => 2, 'severity' => 'warning', 'context' => false],
        'superhuman_speed' => ['weight' => 35, 'max' => 1, 'severity' => 'warning', 'context' => false],
        'transcription_typing' => ['weight' => 30, 'max' => 2, 'severity' => 'warning', 'context' => false],
        'peer_collusion' => ['weight' => 30, 'max' => 1, 'severity' => 'warning', 'context' => false],
        'shadow_dom_unlisted' => ['weight' => 20, 'max' => 1, 'severity' => 'info', 'context' => false],
        'pointer_linear' => ['weight' => 20, 'max' => 2, 'severity' => 'info', 'context' => false],
        'question_copy' => ['weight' => 15, 'max' => 3, 'severity' => 'info', 'context' => false],
        'devtools_suspected' => ['weight' => 10, 'max' => 1, 'severity' => 'info', 'context' => true],
        'tab_blur' => ['weight' => 5, 'max' => 2, 'severity' => 'info', 'context' => true],
    ];

    /** Raw event types accepted from the browser. */
    public const CLIENT_TYPES = [
        'shadow_dom', 'war_probe_hit', 'webdriver', 'decoy_option_selected', 'untrusted_input', 'injected_ui',
        'copy', 'paste', 'tab_blur', 'tab_focus', 'typing_burst', 'pointer_anomaly', 'answer_timing', 'answer',
        'devtools', 'essay_snapshot',
    ];

    /** Event types written by the server itself. */
    public const SERVER_TYPES = ['heartbeat_gap', 'heartbeat_invalid', 'peer_collusion'];

    /**
     * Configured weight of a finding.
     *
     * @param string $finding
     * @return int
     */
    public static function weight(string $finding): int {
        if (!isset(self::FINDINGS[$finding])) {
            return 0;
        }
        $configured = get_config('quizaccess_shield', 'weight_' . $finding);
        if ($configured === false || $configured === '' || !is_numeric($configured)) {
            return self::FINDINGS[$finding]['weight'];
        }
        return max(0, min(200, (int)$configured));
    }

    /**
     * Max counted occurrences of a finding.
     *
     * @param string $finding
     * @return int
     */
    public static function max(string $finding): int {
        return self::FINDINGS[$finding]['max'] ?? 1;
    }

    /**
     * Severity of a finding.
     *
     * @param string $finding
     * @return string
     */
    public static function severity(string $finding): string {
        return self::FINDINGS[$finding]['severity'] ?? self::SEVERITY_INFO;
    }

    /**
     * Whether a finding is context only.
     *
     * @param string $finding
     * @return bool
     */
    public static function is_context(string $finding): bool {
        return !empty(self::FINDINGS[$finding]['context']);
    }
}
