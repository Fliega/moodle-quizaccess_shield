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
 * Canary watermark encoder and leak decoder.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace quizaccess_shield\local;

/**
 * Invisible canary watermark and homoglyph fingerprint.
 *
 * Canary: 32-bit user id + 32-bit attempt id + CRC-4 + 32-bit signature made with the seed of the attempt,
 * written as zero-width characters between two invisible separators. The browser inserts it into question text
 * (antiscrape.js); the decoder reads it back.
 *
 * Homoglyphs: for each Latin word of four or more letters a hash of (attempt seed, word) decides whether one
 * letter is swapped for a Cyrillic look-alike. The same rule in PHP and JavaScript lets the decoder match leaked
 * text to an attempt even when a site strips zero-width characters.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class watermark {
    /** Bit 0. */
    public const ZW0 = "\u{200B}";
    /** Bit 1. */
    public const ZW1 = "\u{200C}";
    /** Frame marker. */
    public const MARK = "\u{2063}";
    /** Payload length in bits. */
    public const BITS = 68;
    /** Bits of the signature after the checksum. */
    public const SIGNATURE_BITS = 32;

    /** Latin letters and their Cyrillic look-alikes used for fingerprinting. */
    public const HOMOGLYPHS = [
        'a' => "\u{0430}", 'e' => "\u{0435}", 'o' => "\u{043E}", 'c' => "\u{0441}", 'p' => "\u{0440}",
        'x' => "\u{0445}", 'y' => "\u{0443}", 'A' => "\u{0410}", 'E' => "\u{0415}", 'O' => "\u{041E}",
        'C' => "\u{0421}", 'P' => "\u{0420}", 'B' => "\u{0412}", 'H' => "\u{041D}", 'K' => "\u{041A}",
        'M' => "\u{041C}", 'T' => "\u{0422}", 'X' => "\u{0425}",
    ];

    /**
     * New random seed for an attempt.
     *
     * @return string 32 hex characters
     */
    public static function new_seed(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Payload bits for a user and attempt.
     *
     * @param int $userid
     * @param int $attemptid
     * @return string 68 characters of 0 and 1
     */
    public static function encode_bits(int $userid, int $attemptid): string {
        $data = str_pad(decbin($userid & 0xFFFFFFFF), 32, '0', STR_PAD_LEFT)
            . str_pad(decbin($attemptid & 0xFFFFFFFF), 32, '0', STR_PAD_LEFT);
        return $data . str_pad(decbin(self::crc4($data)), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Canary string (invisible) for a user and attempt.
     *
     * @param int $userid
     * @param int $attemptid
     * @return string
     */
    public static function canary(int $userid, int $attemptid): string {
        return self::MARK . strtr(self::encode_bits($userid, $attemptid), ['0' => self::ZW0, '1' => self::ZW1]) . self::MARK;
    }

    /**
     * Bits of a canary with the signature that only the browser of this attempt and the server can make.
     *
     * The signature follows the checksum, so marks without one, written by versions before 3.0.2, decode the same way.
     *
     * @param int $userid
     * @param int $attemptid
     * @param string $seed watermark seed of the attempt
     * @return string
     */
    public static function signed_bits(int $userid, int $attemptid, string $seed): string {
        $signature = substr(hash_hmac('sha256', "canary|$userid|$attemptid", $seed), 0, self::SIGNATURE_BITS / 4);
        return self::encode_bits($userid, $attemptid)
            . str_pad(decbin((int)hexdec($signature)), self::SIGNATURE_BITS, '0', STR_PAD_LEFT);
    }

    /**
     * Whether a text has the canary of an attempt with a valid signature.
     *
     * @param string $text
     * @param int $userid
     * @param int $attemptid
     * @param string $seed watermark seed of the attempt
     * @return bool
     */
    public static function is_signed(string $text, int $userid, int $attemptid, string $seed): bool {
        $bits = self::signed_bits($userid, $attemptid, $seed);
        return str_contains($text, strtr($bits, ['0' => self::ZW0, '1' => self::ZW1]));
    }

    /**
     * CRC-4 (polynomial x^4 + x + 1) over a bit string, most significant bit first.
     *
     * @param string $bits
     * @return int 0..15
     */
    public static function crc4(string $bits): int {
        $crc = 0;
        $len = strlen($bits);
        for ($i = 0; $i < $len; $i++) {
            $feedback = (($crc >> 3) & 1) ^ ($bits[$i] === '1' ? 1 : 0);
            $crc = ($crc << 1) & 0xF;
            if ($feedback) {
                $crc ^= 0x3;
            }
        }
        return $crc;
    }

    /**
     * Find every canary in a text.
     *
     * @param string $text
     * @return array[] unique list of ['userid' => int, 'attemptid' => int, 'occurrences' => int]
     */
    public static function decode_all(string $text): array {
        $found = [];
        $pattern = '/' . self::MARK . '?([' . self::ZW0 . self::ZW1 . ']{' . self::BITS . '})' . self::MARK . '?/u';
        if (!preg_match_all($pattern, $text, $matches)) {
            return [];
        }
        foreach ($matches[1] as $run) {
            $bits = strtr($run, [self::ZW0 => '0', self::ZW1 => '1']);
            if (strlen($bits) !== self::BITS) {
                continue;
            }
            $data = substr($bits, 0, 64);
            if (self::crc4($data) !== bindec(substr($bits, 64, 4))) {
                continue;
            }
            $userid = (int)bindec(substr($data, 0, 32));
            $attemptid = (int)bindec(substr($data, 32, 32));
            $key = $userid . ':' . $attemptid;
            if (!isset($found[$key])) {
                $found[$key] = ['userid' => $userid, 'attemptid' => $attemptid, 'occurrences' => 0];
            }
            $found[$key]['occurrences']++;
        }
        return array_values($found);
    }

    /**
     * 32-bit FNV-1a hash over UTF-8 bytes. Mirrors fnv1a() in amd/src/antiscrape.js.
     *
     * @param string $input
     * @return int
     */
    public static function fnv1a(string $input): int {
        $hash = 0x811C9DC5;
        $len = strlen($input);
        for ($i = 0; $i < $len; $i++) {
            $hash ^= ord($input[$i]);
            $hash = ($hash * 0x01000193) & 0xFFFFFFFF;
        }
        return $hash;
    }

    /**
     * Homoglyph plan for one Latin word: which letter (if any) is swapped.
     *
     * @param string $seed attempt seed
     * @param string $word Latin letters only
     * @return int|null index of the swapped letter, or null when the word stays unchanged
     */
    public static function plan(string $seed, string $word): ?int {
        if (strlen($word) < 4 || !preg_match('/^[A-Za-z]+$/', $word)) {
            return null;
        }
        $hash = self::fnv1a($seed . '|' . strtolower($word));
        if ($hash % 3 !== 0) {
            return null;
        }
        $candidates = [];
        $len = strlen($word);
        for ($i = 0; $i < $len; $i++) {
            if (isset(self::HOMOGLYPHS[$word[$i]])) {
                $candidates[] = $i;
            }
        }
        if (!$candidates) {
            return null;
        }
        return $candidates[($hash >> 8) % count($candidates)];
    }

    /**
     * Apply the homoglyph plan to a text (used by tests and by the decoder preview).
     *
     * @param string $seed
     * @param string $text
     * @return string
     */
    public static function apply_homoglyphs(string $seed, string $text): string {
        return preg_replace_callback('/[A-Za-z]{4,}/', static function (array $m) use ($seed): string {
            $word = $m[0];
            $index = self::plan($seed, $word);
            if ($index === null) {
                return $word;
            }
            return substr($word, 0, $index) . self::HOMOGLYPHS[$word[$index]] . substr($word, $index + 1);
        }, $text) ?? $text;
    }

    /**
     * Whether a text contains any of the look-alike characters.
     *
     * @param string $text
     * @return bool
     */
    public static function has_homoglyphs(string $text): bool {
        foreach (self::HOMOGLYPHS as $glyph) {
            if (str_contains($text, $glyph)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove the hidden instruction for AI solvers, which is part of a copied question text.
     *
     * Its words never have look-alike letters. In a short question they outweigh the real words, and no attempt would match.
     *
     * @param string $text leaked text
     * @return string
     */
    public static function strip_instruction(string $text): string {
        $strings = get_string_manager();
        foreach (array_keys($strings->get_list_of_translations(true)) as $lang) {
            $words = preg_split('/\s+/u', trim($strings->get_string('honeypottext', 'quizaccess_shield', '{marker}', $lang)));
            $pattern = implode('\s+', array_map(static fn(string $word): string => preg_quote($word, '/'), $words));
            $pattern = str_replace(preg_quote('{marker}', '/'), '[A-Z][a-z]+\d{2}', $pattern);
            $text = preg_replace('/' . $pattern . '/u', ' ', $text) ?? $text;
        }
        return $text;
    }

    /**
     * Compare the homoglyph pattern of a leaked text with the plan of one seed.
     *
     * @param string $text leaked text
     * @param string $seed attempt seed
     * @return array ['matches' => int, 'mismatches' => int, 'score' => float]
     */
    public static function homoglyph_score(string $text, string $seed): array {
        $reverse = array_flip(self::HOMOGLYPHS);
        $matches = 0;
        $mismatches = 0;
        $letters = 'A-Za-z' . implode('', self::HOMOGLYPHS);
        if (!preg_match_all('/[' . $letters . ']+/u', $text, $tokens)) {
            return ['matches' => 0, 'mismatches' => 0, 'score' => 0.0];
        }
        foreach ($tokens[0] as $token) {
            $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY);
            $latin = '';
            $observed = [];
            foreach ($chars as $i => $char) {
                if (isset($reverse[$char])) {
                    $latin .= $reverse[$char];
                    $observed[] = $i;
                } else {
                    $latin .= $char;
                }
            }
            if (strlen($latin) < 4 || !preg_match('/^[A-Za-z]+$/', $latin)) {
                continue;
            }
            $expected = self::plan($seed, $latin);
            if ($expected === null) {
                if ($observed) {
                    $mismatches++;
                }
                continue;
            }
            if ($observed === [$expected]) {
                $matches++;
            } else {
                $mismatches++;
            }
        }
        $total = $matches + $mismatches;
        return ['matches' => $matches, 'mismatches' => $mismatches, 'score' => $total ? (float)($matches / $total) : 0.0];
    }

    /**
     * Strip zero-width characters and map look-alikes back to Latin.
     *
     * @param string $text
     * @return string
     */
    public static function normalise(string $text): string {
        $text = str_replace([self::ZW0, self::ZW1, self::MARK], '', $text);
        return strtr($text, array_flip(self::HOMOGLYPHS));
    }

    /**
     * Made-up marker word for the honeypot of an attempt (pronounceable, not a real word).
     *
     * @param string $seed
     * @return string
     */
    public static function marker(string $seed): string {
        $syllables = ['ka', 'lo', 'mi', 'ven', 'tu', 'ra', 'sol', 'qu', 'der', 'ix', 'no', 'bel', 'zu', 'tor', 'phe', 'lan'];
        $hash = self::fnv1a('marker|' . $seed);
        $word = '';
        for ($i = 0; $i < 3; $i++) {
            $word .= $syllables[($hash >> ($i * 4)) & 0xF];
        }
        return ucfirst($word) . (($hash >> 16) % 90 + 10);
    }
}
