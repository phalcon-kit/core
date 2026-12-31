<?php

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PhalconKit\Tests\Unit\Support;

use PhalconKit\Support\MultibyteRegex;
use PhalconKit\Tests\Unit\AbstractUnit;
use PHPUnit\Framework\Attributes\DataProvider;

class MultibyteRegexTest extends AbstractUnit
{
    /**
     * Expected values were recorded from mb_ereg_replace() on PHP 8.5.
     */
    #[DataProvider('replacements')]
    public function testKeepsMultibyteRegexResults(string $pattern, string $replacement, string $text, string $expected): void
    {
        $this->assertSame($expected, MultibyteRegex::replace($pattern, $replacement, $text));
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function replacements(): array
    {
        $text = "a\x01\u{85}\u{E9}\u{4F60}\u{1F331}";

        return [
            'negated byte range keeps all scripts' => ['[^\x20-\x7E\xA0-\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'negated range from ASCII' => ['[^\x20-\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'negated range from a literal' => ['[^ -\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'negated partial byte range' => ['[^a\x80-\x9F]', '', $text, 'a'],
            'positive byte range matches ASCII only' => ['[\x00-\x1F\x7F-\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'positive byte range alone matches nothing' => ['[\xA0-\xFF]', '', $text, $text],
            'negated partial byte range alone matches all' => ['[^\x80-\x9F]', '', $text, ''],
            'consecutive bytes are one character' => ['\xC3\xA9', '', $text, "a\x01\u{85}\u{4F60}\u{1F331}"],
            'consecutive bytes in a class' => ['[\xC3\xA9\xE4\xBD\xA0]', '', $text, "a\x01\u{85}\u{1F331}"],
            'byte range below FF keeps all scripts' => ['[^\x20-\x7E\xA0-\xFE]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'byte range from a letter' => ['[^a-\xFE]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'byte range from a slash' => ['[^/-\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'byte range from an escaped bracket' => ['[^\]-\xFF]', '', $text, "a\u{85}\u{E9}\u{4F60}\u{1F331}"],
            'byte range from a code point' => ['[^\x20-\x7E\x{A0}-\xFF]', '', $text, "a\u{E9}"],
            'byte range beside a digit class' => ['[^[:digit:]\xA0-\xFF]', '', "1\u{4F60}", '1'],
            'byte range beside a non-ASCII literal' => ["[^\\xA0-\\xFF\u{E9}]", '', $text, "\u{E9}"],
            'byte range before a caret' => ['[\x80-\xFF^a]', '', 'a^b', 'b'],
            'byte range between a hyphen and a letter' => ['[a\x80-\xFF-c]', '', 'abc-', 'b'],
            'byte range after a null and before a digit' => ['[\0\x80-\xFF1]', '', "\x00\x011", "\x01"],
            'one-digit escape beside a byte range' => ['[^\x9\x20-\x7E\xA0-\xFF]', '', "\t\n\u{4F60}", "\t\u{4F60}"],
            'consecutive bytes beside a byte range' => ['[\xC3\xA9\xA0-\xFF]', '', $text, "a\x01\u{85}\u{4F60}\u{1F331}"],
            'uppercase X is not a byte' => ['\Xc3\Xa9', '', $text, $text],
            'code point range' => ['[\x{80}-\x{FF}]', '', $text, "a\x01\u{4F60}\u{1F331}"],
            'escaped backslash' => ['\\\\xA0', '-', 'a\xA0b', 'a-b'],
            'slash' => ['a/b', '-', 'a/b', '-'],
            'escaped slash' => ['a\/b', '-', 'a/b', '-'],
            'unbalanced brace' => ['[{]', '-', 'a{b', 'a-b'],
            'leading bracket' => ['[]a]', '-', 'a]b', '--b'],
            'dot matches newline' => ['a.b', '-', "a\nb", '-'],
            'anchors match the whole text' => ['^b', '-', "a\nb", "a\nb"],
            'dollar is literal' => ['b', '$0', 'abc', 'a$0c'],
            'group reference' => ['(b)', '<\1\0>', 'abc', 'a<bb>c'],
            'unknown group reference' => ['b', '\2', 'abc', 'a\2c'],
            'group that did not match' => ['(b)|(c)', '[\1\2]', 'abc', 'a[b][c]'],
            'named group reference' => ['(?<name>b)', '<\k<name>>', 'abc', 'a<b>c'],
            'repeated group in a long text' => ['(a)+', 'X', str_repeat('a', 10000) . 'END', 'XEND'],
            'digit after group reference' => ['(b)', '\11', 'abc', 'ab1c'],
        ];
    }

    public function testReturnsNullForInvalidText(): void
    {
        $this->assertNull(MultibyteRegex::replace('a', '', "b\xFFa"));
    }
}
