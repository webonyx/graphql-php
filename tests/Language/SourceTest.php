<?php declare(strict_types=1);

namespace GraphQL\Tests\Language;

use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use PHPUnit\Framework\TestCase;

final class SourceTest extends TestCase
{
    /** @return iterable<array{string, int, SourceLocation}> */
    public static function locations(): iterable
    {
        yield 'single line' => ['ab', 1, new SourceLocation(1, 2)];
        yield 'after ASCII line' => ["ab\ncd", 4, new SourceLocation(2, 2)];
        yield 'after multibyte line' => ["# ä\nxx", 4, new SourceLocation(2, 1)];
        yield 'after several multibyte characters' => ["# äää\nxx", 6, new SourceLocation(2, 1)];
        yield 'invalid UTF-8 before position' => ["a\xff\nb\xffc", 6, new SourceLocation(2, 4)];
        yield 'multibyte on the same line' => ["ä\nää", 3, new SourceLocation(2, 2)];
        yield 'after CRLF and LF' => ["ä\r\nä\nab", 6, new SourceLocation(3, 2)];
        yield 'after CR' => ["a\rb", 2, new SourceLocation(2, 1)];
        yield 'between CR and LF' => ["a\r\nb", 2, new SourceLocation(1, 3)];
        yield 'after line separator' => ["ä\u{2028}x", 2, new SourceLocation(1, 3)];
        yield 'after paragraph separator' => ["a\u{2029}\nx", 3, new SourceLocation(2, 1)];
        yield 'CRLF across checkpoint' => [str_repeat('a', 1023) . "\r\nb", 1025, new SourceLocation(2, 1)];
        yield 'multibyte across checkpoints' => [str_repeat('ä', 1500) . "\nää", 1503, new SourceLocation(2, 3)];
        yield 'line spanning checkpoints' => ["a\n" . str_repeat('ä', 3000), 3002, new SourceLocation(2, 3001)];
        yield 'end of document' => ["a\nbc", 4, new SourceLocation(2, 3)];
        yield 'past end of document' => ["a\nb", 10, new SourceLocation(2, 9)];
        yield 'at checkpoint between CR and LF' => [str_repeat('a', 1023) . "\r\nb", 1024, new SourceLocation(1, 1025)];
        yield 'CR before checkpoint' => [str_repeat('a', 1023) . "\rb", 1025, new SourceLocation(2, 2)];
        yield 'invalid UTF-8 before checkpoint' => [str_repeat('a', 1019) . "\xe2\x80\nbc\nd", 1025, new SourceLocation(3, 2)];
        yield 'LF at start, CR at end' => ["\na\r", 1, new SourceLocation(2, 1)];
    }

    /** @dataProvider locations */
    public function testGetLocation(string $body, int $position, SourceLocation $expected): void
    {
        self::assertEquals($expected, (new Source($body))->getLocation($position));
    }

    /** @see it('gets locations in an empty source') */
    public function testGetsLocationsInAnEmptySource(): void
    {
        self::assertEquals(new SourceLocation(1, 1), (new Source(''))->getLocation(0));
    }

    /** @see it('gets locations in a source without line endings') */
    public function testGetsLocationsInASourceWithoutLineEndings(): void
    {
        $source = new Source('abc');

        self::assertEquals(new SourceLocation(1, 1), $source->getLocation(0));
        self::assertEquals(new SourceLocation(1, 3), $source->getLocation(2));
        self::assertEquals(new SourceLocation(1, 4), $source->getLocation(3));
    }

    /** @see it('gets locations before, on, and after different line endings') */
    public function testGetsLocationsBeforeOnAndAfterDifferentLineEndings(): void
    {
        self::assertEquals([
            new SourceLocation(1, 1),
            new SourceLocation(1, 2),
            new SourceLocation(2, 1),
            new SourceLocation(2, 2),
            new SourceLocation(3, 1),
            new SourceLocation(3, 2),
            new SourceLocation(3, 3),
            new SourceLocation(4, 1),
            new SourceLocation(4, 2),
        ], self::locationsOfEveryPosition(new Source("a\nb\rc\r\nd")));
    }

    /** @see it('gets locations around consecutive and trailing line endings') */
    public function testGetsLocationsAroundConsecutiveAndTrailingLineEndings(): void
    {
        self::assertEquals([
            new SourceLocation(1, 1),
            new SourceLocation(2, 1),
            new SourceLocation(3, 1),
            new SourceLocation(3, 2),
            new SourceLocation(4, 1),
        ], self::locationsOfEveryPosition(new Source("\n\r\r\n")));
    }

    /** @see it('does not treat Unicode line and paragraph separators as line endings') */
    public function testDoesNotTreatUnicodeLineAndParagraphSeparatorsAsLineEndings(): void
    {
        $source = new Source("a\u{2028}b\u{2029}c");

        self::assertEquals(new SourceLocation(1, 3), $source->getLocation(2));
        self::assertEquals(new SourceLocation(1, 5), $source->getLocation(4));
    }

    /** @see it('counts UTF-16 code units'), but counts Unicode characters */
    public function testCountsUnicodeCharacters(): void
    {
        $source = new Source("\u{1F600}\u{E9}");

        self::assertEquals(new SourceLocation(1, 2), $source->getLocation(1));
        self::assertEquals(new SourceLocation(1, 3), $source->getLocation(2));
    }

    /** @see it('gets locations relative to the source body despite its location offset') */
    public function testGetsLocationsRelativeToTheSourceBodyDespiteItsLocationOffset(): void
    {
        $source = new Source("a\nb", 'example.graphql', new SourceLocation(10, 20));

        self::assertEquals(new SourceLocation(1, 1), $source->getLocation(0));
        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
    }

    /** @see it('handles repeated calls with positions in any order') */
    public function testHandlesRepeatedCallsWithPositionsInAnyOrder(): void
    {
        $source = new Source("a\nb");

        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
        self::assertEquals(new SourceLocation(1, 2), $source->getLocation(1));
        self::assertEquals(new SourceLocation(1, 1), $source->getLocation(0));
        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
    }

    /** @see it('uses the current source body on each call') */
    public function testUsesTheCurrentSourceBodyOnEachCall(): void
    {
        $source = new Source("a\nb");

        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
        $source->body = 'a b';
        self::assertEquals(new SourceLocation(1, 3), $source->getLocation(2));
        $source->body = "\r\nb";
        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
    }

    /** @return list<SourceLocation> */
    private static function locationsOfEveryPosition(Source $source): array
    {
        return array_map([$source, 'getLocation'], range(0, $source->length));
    }

    public function testResolvesEarlierPositionAfterLaterLookup(): void
    {
        $source = new Source(str_repeat("a\n", 2000));
        $source->getLocation(3001);

        self::assertEquals(new SourceLocation(2, 1), $source->getLocation(2));
    }

    public function testRecomputesLocationAfterBodyChange(): void
    {
        $source = new Source('ab');
        $source->getLocation(1);
        $source->body = str_repeat('a', 2000) . "\nb";

        self::assertEquals(new SourceLocation(2, 2), $source->getLocation(2002));
    }

    /** @return iterable<array{string, int, string|null}> */
    public static function lines(): iterable
    {
        yield 'first line' => ["ab\ncd", 1, 'ab'];
        yield 'last line' => ["ab\ncd", 2, 'cd'];
        yield 'past last line' => ["ab\ncd", 3, null];
        yield 'before first line' => ["ab\ncd", 0, null];
        yield 'empty line after CRLF' => ["ab\r\n", 2, ''];
        yield 'line separator within line' => ["a\u{2028}ä\nb", 1, "a\u{2028}ä"];
        yield 'after CR' => ["a\rb", 2, 'b'];
        yield 'line ending at checkpoint between CR and LF' => [str_repeat('a', 1023) . "\r\nb", 1, str_repeat('a', 1023)];
        yield 'beyond checkpoints' => [str_repeat("a\n", 1500) . 'b', 1501, 'b'];
        yield 'CRLF across checkpoint' => [str_repeat('a', 1023) . "\r\nb", 2, 'b'];
        yield 'invalid UTF-8' => ["\xff\nb", 1, '?'];
    }

    /** @dataProvider lines */
    public function testReadsLineByNumber(string $body, int $line, ?string $expected): void
    {
        self::assertSame($expected, (new Source($body))->getLine($line));
    }

    /** @runInSeparateProcess */
    public function testGetLocationAfterManyLinesWithinBoundedMemory(): void
    {
        $source = new Source(str_repeat("\n", 600000));
        ini_set('memory_limit', (string) (memory_get_usage() + 16 * 1024 * 1024));

        self::assertEquals(new SourceLocation(600001, 1), $source->getLocation(600000));
    }
}
