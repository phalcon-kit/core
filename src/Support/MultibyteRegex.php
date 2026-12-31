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
 * Patterns use PCRE syntax without delimiters, and `.` matches newlines. Three
 * habits of `mb_ereg_replace()` are kept, because PCRE would silently change
 * other text:
 * - Raw bytes such as `\xA0-\xFF` in a character class are bytes, not the
 *   characters U+00A0 to U+00FF. See `convertClass()`.
 * - Consecutive bytes such as `\xC3\xA9` are one UTF-8 character.
 * - `$` in the replacement is literal. Groups are `\0` to `\9` and `\k<name>`.
 *
 * @internal
 */
final class MultibyteRegex
{
    /** A slash, an escape, or the escaped bytes of one UTF-8 character. */
    private const string TOKEN = '/\\\\x[c-dC-D][0-9a-fA-F]' . self::NEXT_BYTE
        . '|\\\\x[eE][0-9a-fA-F](?:' . self::NEXT_BYTE . '){2}'
        . '|\\\\x[fF][0-4](?:' . self::NEXT_BYTE . '){3}|\\\\.|\//s';

    private const string NEXT_BYTE = '\\\\x[89abAB][0-9a-fA-F]';

    private const string CHARACTER_CLASS = '/\\\\.|\[(\^?)(\]?(?:\\\\.|\[:\^?\w+:\]|[^\]\\\\])*+)\]/su';

    /** One character in a class: an escape or a literal. */
    private const string CHARACTER = '\\\\x\{\w+\}|\\\\x[0-9a-fA-F]{1,2}|\\\\o\{\w+\}|\\\\c.|\\\\[0-7]{1,3}'
        . '|\\\\[abefnrt]|\\\\\W|[^\\\\]';

    /** Escapes for characters beyond ASCII, other than raw bytes. */
    private const string WIDE = '/^(?:[^\x00-\x7F]|\\\\x\{0*(?:[89a-f][0-9a-f]|[1-9a-f][0-9a-f]{2,})\}'
        . '|\\\\o\{0*(?:[2-7][0-7]{2}|[1-7][0-7]{3,})\}|\\\\[23][0-7]{2})/iu';

    private function __construct()
    {
    }

    /**
     * Replace every match in a UTF-8 string.
     *
     * @return string|null The new text, or null when the pattern is invalid,
     *     the text is not valid UTF-8, or PCRE reaches one of its limits. Only an
     *     invalid pattern raises a warning.
     */
    public static function replace(string $pattern, string $replacement, string $string): ?string
    {
        $regex = self::convert($pattern) . '/us';
        $result = self::run('/' . $regex, $replacement, $string);

        // The compiled code has a small stack. PCRE's interpreter does not.
        return $result === null && preg_last_error() === PREG_JIT_STACKLIMIT_ERROR
            ? self::run('/(*NO_JIT)' . $regex, $replacement, $string)
            : $result;
    }

    /**
     * @param non-empty-string $regex
     */
    private static function run(string $regex, string $replacement, string $string): ?string
    {
        if (strpbrk($replacement, '\\$') === false) {
            return preg_replace($regex, $replacement, $string);
        }

        return preg_replace_callback(
            $regex,
            static fn (array $groups): string => (string)preg_replace_callback(
                '/\\\\(?:(\d)|k<(\w+)>)/',
                static function (array $reference) use ($groups): string {
                    $group = $reference[2] ?? $reference[1];

                    return array_key_exists($group, $groups) ? ($groups[$group] ?? '') : $reference[0];
                },
                $replacement
            ),
            $string,
            flags: PREG_UNMATCHED_AS_NULL
        );
    }

    /**
     * Escape delimiters and give raw bytes their `mb_ereg_replace()` meaning.
     */
    private static function convert(string $pattern): string
    {
        $pattern = (string)preg_replace_callback(
            self::TOKEN,
            static function (array $token): string {
                if ($token[0] === '/') {
                    return '\/';
                }
                $text = strlen($token[0]) < 8 ? '' : (string)hex2bin(str_replace('\x', '', $token[0]));

                return mb_check_encoding($text, 'UTF-8') && $text !== ''
                    ? sprintf('\x{%X}', (int)mb_ord($text, 'UTF-8'))
                    : $token[0];
            },
            $pattern
        );

        return preg_replace_callback(self::CHARACTER_CLASS, self::convertClass(...), $pattern) ?? $pattern;
    }

    /**
     * Convert a character class that contains raw bytes from `\x80` to `\xFF`.
     *
     * `mb_ereg_replace()` matched only the ASCII part of such ranges. A range
     * that reached the first bytes of UTF-8 characters, such as `\xA0-\xFF`, also
     * excluded all non-ASCII text from a negated class, unless the class had
     * other members beyond ASCII, such as `\d`, `[:alpha:]`, or `é`.
     *
     * @param array<array-key, string> $class
     */
    private static function convertClass(array $class): string
    {
        if (!isset($class[2]) || preg_match('/\\\\x[89a-fA-F][0-9a-fA-F]/', $class[2]) !== 1) {
            return $class[0];
        }

        preg_match_all(
            '/(\[:\^?\w+:\]|\\\\[pP](?:\{[^}]*\}|.))|(' . self::CHARACTER . ')(?:-(' . self::CHARACTER . '))?|\\\\./su',
            $class[2],
            $found,
            PREG_SET_ORDER
        );

        $members = '';
        $coversUtf8 = false;
        $hasWideMember = false;
        foreach ($found as $member) {
            $from = $member[2] ?? '';
            $to = $member[3] ?? $from;
            if ($from === '') {
                $hasWideMember = true;
                $members .= $member[0];
            } elseif (self::isByte($to) && preg_match(self::WIDE, $from) !== 1) {
                $members .= self::isByte($from) ? '' : self::escapeMember($from) . '-\x7F';
                if (strcasecmp($to, '\xF5') >= 0 && (!self::isByte($from) || strcasecmp($from, '\xF5') < 0)) {
                    $coversUtf8 = true;
                }
            } else {
                $members .= self::escapeMember($from) . (isset($member[3]) ? '-' . self::escapeMember($to) : '');
                if (preg_match(self::WIDE, $from) === 1 || preg_match(self::WIDE, $to) === 1) {
                    $hasWideMember = true;
                }
            }
        }

        if ($class[1] === '^' && $coversUtf8 && !$hasWideMember) {
            $members .= '\x{80}-\x{10FFFF}';
        }

        // Without members, a class matches nothing and its negation anything.
        return $members === '' ? ($class[1] === '^' ? '.' : '(?!)') : '[' . $class[1] . $members . ']';
    }

    private static function isByte(string $character): bool
    {
        return preg_match('/^\\\\x[89a-f][0-9a-f]$/i', $character) === 1;
    }

    /**
     * Write an ASCII character so that its neighbours cannot change its meaning.
     */
    private static function escapeMember(string $character): string
    {
        if (in_array($character, ['^', '-', ']', '['], true)) {
            return '\\' . $character;
        }

        // `\0` and `\x9` would absorb a digit that follows them.
        return preg_match('/^\\\\(?:([0-7]{1,2})|x([0-9a-f]))$/i', $character, $digits) === 1
            ? sprintf('\x%02X', isset($digits[2]) ? hexdec($digits[2]) : octdec($digits[1]))
            : $character;
    }
}
