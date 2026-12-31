<?php

declare(strict_types=1);

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

namespace PhalconKit\Support;

/**
 * Replaces `mb_ereg_replace()`, which PHP 8.6 deprecates, with PCRE.
 *
 * Patterns use PCRE syntax without delimiters, and `.` matches newlines. These
 * differences are handled so that patterns written for `mb_ereg_replace()` do
 * not remove more text than before:
 * - A byte range such as `\xA0-\xFF` in a character class. PCRE reads it as the
 *   characters U+00A0 to U+00FF, so `[^\x20-\x7E\xA0-\xFF]` would remove every
 *   other script. The old engine kept all non-ASCII text.
 * - Consecutive bytes such as `\xC3\xA9`, which are one UTF-8 character.
 * - `$` in the replacement, which stays literal. Groups are `\0` to `\9`.
 *
 * @internal
 */
final class MultibyteRegex
{
    private const string CHARACTER_CLASS = '/\\\\.|\[(\^?)(\]?(?:\\\\.|\[:\^?\w+:\]|[^\]\\\\])*)\]/su';

    private function __construct()
    {
    }

    /**
     * Replace every match in a UTF-8 string.
     *
     * @return string|null The new text, or null when the pattern is invalid or
     *     the text is not valid UTF-8. An invalid pattern also raises a warning.
     */
    public static function replace(string $pattern, string $replacement, string $string): ?string
    {
        $regex = '/' . self::convert($pattern) . '/us';
        if (strpbrk($replacement, '\\$') === false) {
            return preg_replace($regex, $replacement, $string);
        }

        return preg_replace_callback(
            $regex,
            static fn (array $groups): string => (string)preg_replace_callback(
                '/\\\\(\d)/',
                static fn (array $reference): string => $groups[(int)$reference[1]] ?? $reference[0],
                $replacement
            ),
            $string
        );
    }

    /**
     * Escape delimiters and give raw bytes their `mb_ereg_replace()` meaning.
     */
    private static function convert(string $pattern): string
    {
        $pattern = (string)preg_replace_callback(
            '/(?:\\\\x[89a-f][0-9a-f]){2,}|\\\\.|\//is',
            static function (array $token): string {
                if ($token[0] === '/') {
                    return '\/';
                }
                if (strlen($token[0]) < 8) {
                    return $token[0];
                }

                // Consecutive bytes such as `\xC3\xA9` are one UTF-8 character.
                $text = (string)hex2bin(str_ireplace('\x', '', $token[0]));

                return mb_check_encoding($text, 'UTF-8')
                    ? implode('', array_map(
                        static fn (string $character): string => sprintf('\x{%X}', (int)mb_ord($character, 'UTF-8')),
                        mb_str_split($text, 1, 'UTF-8')
                    ))
                    : $token[0];
            },
            $pattern
        );

        if (preg_match('/-\\\\x[89a-f][0-9a-f]/i', $pattern) !== 1) {
            return $pattern;
        }

        return preg_replace_callback(self::CHARACTER_CLASS, self::convertClass(...), $pattern) ?? $pattern;
    }

    /**
     * Convert ranges that end in a raw byte, such as `\xA0-\xFF`.
     *
     * `mb_ereg_replace()` matched only their ASCII part. In a negated class, a
     * range up to `\xFF` also excluded all non-ASCII text.
     *
     * @param array<array-key, string> $class
     */
    private static function convertClass(array $class): string
    {
        if (!isset($class[2])) {
            return $class[0];
        }

        $negated = $class[1] === '^';
        $members = (string)preg_replace_callback(
            '/(\\\\x[0-9a-f]{2}|\\\\[abefnrtv0]|[\x01-\x5B\x5D-\x7F])-\\\\x([89a-f][0-9a-f])|\\\\./is',
            static function (array $range) use ($negated): string {
                if (!isset($range[2])) {
                    return $range[0];
                }
                $isAscii = preg_match('/^\\\\x[89a-f]/i', $range[1]) !== 1;

                return ($isAscii ? $range[1] . '-\x7F' : '')
                    . ($negated && strcasecmp($range[2], 'ff') === 0 ? '\x{80}-\x{10FFFF}' : '');
            },
            $class[2]
        );

        // Without members, a class matches nothing and its negation anything.
        return $members === '' ? ($negated ? '.' : '(?!)') : '[' . $class[1] . $members . ']';
    }
}
