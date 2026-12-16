<?php declare(strict_types=1);

namespace GraphQL\Tests\Utils;

use GraphQL\Utils\Utils;
use PHPUnit\Framework\TestCase;

final class SuggestionListTest extends TestCase
{
    /**
     * @see describe('suggestionList')
     * @see it('Returns results when input is empty')
     */
    public function testReturnsResultsWhenInputIsEmpty(): void
    {
        self::assertSame(
            ['a'],
            Utils::suggestionList('', ['a']),
        );
    }

    /** @see it('Returns empty array when there are no options') */
    public function testReturnsEmptyArrayWhenThereAreNoOptions(): void
    {
        self::assertSame(
            [],
            Utils::suggestionList('input', []),
        );
    }

    /** @see it('Returns options with small lexical distance') */
    public function testReturnsOptionsWithSmallLexicalDistance(): void
    {
        self::assertSame(
            ['green'],
            Utils::suggestionList('greenish', ['green']),
        );
        self::assertSame(
            ['greenish'],
            Utils::suggestionList('green', ['greenish']),
        );
    }

    /** @see it('Rejects options with distance that exceeds threshold') */
    public function testRejectsOptionsWithDistanceThatExceedsThreshold(): void
    {
        self::assertSame(
            ['aaab'],
            Utils::suggestionList('aaaa', ['aaab']),
        );
        self::assertSame(
            ['aabb'],
            Utils::suggestionList('aaaa', ['aabb']),
        );
        self::assertSame(
            [],
            Utils::suggestionList('aaaa', ['abbb']),
        );
        self::assertSame(
            [],
            Utils::suggestionList('ab', ['ca']),
        );
    }

    /** @see it('Returns options with different case') */
    public function testReturnsOptionsWithDifferentCase(): void
    {
        self::assertSame(
            ['VERYLONGSTRING'],
            Utils::suggestionList('verylongstring', ['VERYLONGSTRING']),
        );
        self::assertSame(
            ['verylongstring'],
            Utils::suggestionList('VERYLONGSTRING', ['verylongstring']),
        );
        self::assertSame(
            ['VeryLongString'],
            Utils::suggestionList('VERYLONGSTRING', ['VeryLongString']),
        );
    }

    /** @see it('Returns options with transpositions') */
    public function testReturnsOptionsWithTranspositions(): void
    {
        self::assertSame(
            ['arg'],
            Utils::suggestionList('agr', ['arg']),
        );
        self::assertSame(
            ['123456789'],
            Utils::suggestionList('214365879', ['123456789']),
        );
    }

    /** @see it('Returns options sorted based on lexical distance') */
    public function testReturnsOptionsSortedBasedOnLexicalDistance(): void
    {
        self::assertSame(
            ['abc', 'ab', 'a'],
            Utils::suggestionList('abc', ['a', 'ab', 'abc']),
        );
        self::assertSame(
            ['GraphQL', 'graphics'],
            Utils::suggestionList('GraphQl', ['graphics', 'SQL', 'GraphQL', 'quarks', 'mark']),
        );
    }

    /** @see it('Returns options with the same lexical distance sorted naturally') */
    public function testReturnsOptionsWithTheSameLexicalDistanceSortedNaturally(): void
    {
        self::assertSame(
            ['ax', 'ay', 'az'],
            Utils::suggestionList('a', ['az', 'ax', 'ay']),
        );
        self::assertSame(
            ['foo', 'moo', 'zoo'],
            Utils::suggestionList('boo', ['moo', 'foo', 'zoo']),
        );
        self::assertSame(
            ['a1', 'a2', 'a12'],
            Utils::suggestionList('abc', ['a1', 'a12', 'a2']),
        );
    }

    /** @see it('Returns options sorted first by lexical distance then naturally') */
    public function testReturnsOptionsSortedFirstByLexicalDistanceThenNaturally(): void
    {
        self::assertSame(
            ['customer', 'stomer', 'some', 'store'],
            Utils::suggestionList('csutomer', ['store', 'customer', 'stomer', 'some', 'more']),
        );
    }

    public function testReturnsNumericStringOptionsAsStrings(): void
    {
        self::assertSame(
            ['12', '13', '14'],
            Utils::suggestionList('1', ['12', '13', '14']),
        );
    }

    public function testMeasuresThresholdInCharactersUnderNonUtf8InternalEncoding(): void
    {
        $internalEncoding = mb_internal_encoding();
        mb_internal_encoding('UTF-16');

        try {
            self::assertSame(
                ['abcxyz'],
                Utils::suggestionList('abcdef', ['abcxyz']),
            );
        } finally {
            mb_internal_encoding($internalEncoding);
        }
    }

    public function testMeasuresDistanceInCharactersUnderNonUtf8InternalEncoding(): void
    {
        $internalEncoding = mb_internal_encoding();
        mb_internal_encoding('UTF-16');

        try {
            self::assertSame(
                [],
                Utils::suggestionList('abcd', ['cdab']),
            );
        } finally {
            mb_internal_encoding($internalEncoding);
        }
    }

    public function testUsesBoundedMemoryForOversizedInput(): void
    {
        if (! function_exists('memory_reset_peak_usage')) {
            self::markTestSkipped('Needs memory_reset_peak_usage() from PHP 8.2.');
        }

        $input = str_repeat("\u{00e9}", 1_000_000);
        $memoryBefore = memory_get_usage();
        memory_reset_peak_usage();

        self::assertSame([], Utils::suggestionList($input, ['RED', 'GREEN']));
        self::assertLessThan(10_000_000, memory_get_peak_usage() - $memoryBefore);
    }
}
