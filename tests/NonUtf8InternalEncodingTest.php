<?php declare(strict_types=1);

namespace GraphQL\Tests;

use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use GraphQL\Language\BlockString;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use GraphQL\Utils\LexicalDistance;
use GraphQL\Utils\Utils;
use PHPUnit\Framework\TestCase;

final class NonUtf8InternalEncodingTest extends TestCase
{
    private string $previousInternalEncoding;

    protected function setUp(): void
    {
        $this->previousInternalEncoding = mb_internal_encoding();
        mb_internal_encoding('UTF-16');
    }

    protected function tearDown(): void
    {
        mb_internal_encoding($this->previousInternalEncoding);
    }

    public function testDedentsBlockStringLines(): void
    {
        self::assertSame("ab\ncd", BlockString::dedentBlockStringLines("\n  ab\n  cd"));
    }

    public function testPrintsLongBlockStringOnMultipleLines(): void
    {
        $value = str_repeat('a', 71);

        self::assertSame("\"\"\"\n{$value}\n\"\"\"", BlockString::print($value));
    }

    public function testPadsLineNumbersInPrintedError(): void
    {
        $error = new Error('Message', null, new Source("*\n", 'Test', new SourceLocation(9, 1)), [0]);

        self::assertSame(
            "Message\n\nTest (9:1)\n 9: *\n    ^\n10: \n",
            FormattedError::printError($error)
        );
    }

    public function testSuggestsOnlyOptionsWithinThreshold(): void
    {
        self::assertSame(['abcdex', 'abcdxy'], Utils::suggestionList('abcdef', ['abcdxy', 'abcdex', 'ab']));
    }

    public function testMeasuresLexicalDistanceByCharacter(): void
    {
        self::assertSame(4, (new LexicalDistance('abcd'))->measure('cdab', 10));
    }
}
