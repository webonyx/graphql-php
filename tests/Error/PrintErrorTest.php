<?php declare(strict_types=1);

namespace GraphQL\Tests\Error;

use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use GraphQL\Language\AST\ObjectTypeDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use PHPUnit\Framework\TestCase;

final class PrintErrorTest extends TestCase
{
    /** @see it('prints an line numbers with correct padding') */
    public function testPrintsAnLineNumbersWithCorrectPadding(): void
    {
        $singleDigit = new Error(
            'Single digit line number with no padding',
            null,
            new Source('*', 'Test', new SourceLocation(9, 1)),
            [0]
        );

        $actual = FormattedError::printError($singleDigit);
        $expected = 'Single digit line number with no padding

Test (9:1)
 9: *
    ^
';
        self::assertSame($expected, $actual);

        $doubleDigit = new Error(
            'Left padded first line number',
            null,
            new Source("*\n", 'Test', new SourceLocation(9, 1)),
            [0]
        );
        $actual = FormattedError::printError($doubleDigit);
        $expected = 'Left padded first line number

Test (9:1)
 9: *
    ^
10: 
';
        self::assertSame($expected, $actual);
    }

    /** @see it('prints an error with nodes from different sources') */
    public function testPrintsAnErrorWithNodesFromDifferentSources(): void
    {
        $sourceA = Parser::parse(new Source(
            'type Foo {
  field: String
}',
            'SourceA'
        ));

        /** @var ObjectTypeDefinitionNode $objectDefinitionA */
        $objectDefinitionA = $sourceA->definitions->get(0);
        $fieldTypeA = $objectDefinitionA->fields->get(0)->type;

        $sourceB = Parser::parse(new Source(
            'type Foo {
  field: Int
}',
            'SourceB'
        ));

        /** @var ObjectTypeDefinitionNode $objectDefinitionB */
        $objectDefinitionB = $sourceB->definitions->get(0);
        $fieldTypeB = $objectDefinitionB->fields->get(0)->type;

        $error = new Error(
            'Example error with two nodes',
            [
                $fieldTypeA,
                $fieldTypeB,
            ]
        );

        self::assertSame(
            'Example error with two nodes

SourceA (2:10)
1: type Foo {
2:   field: String
            ^
3: }

SourceB (2:10)
1: type Foo {
2:   field: Int
            ^
3: }
',
            FormattedError::printError($error)
        );
    }

    public function testPadsLineNumbersUnderNonUtf8InternalEncoding(): void
    {
        $internalEncoding = mb_internal_encoding();
        mb_internal_encoding('UTF-16');

        try {
            $error = new Error(
                'Left padded first line number',
                null,
                new Source("*\n", 'Test', new SourceLocation(9, 1)),
                [0]
            );

            self::assertSame(
                'Left padded first line number

Test (9:1)
 9: *
    ^
10: 
',
                FormattedError::printError($error)
            );
        } finally {
            mb_internal_encoding($internalEncoding);
        }
    }

    public function testPrintsLineSeparatorWithinLine(): void
    {
        $error = new Error('After line separator', null, new Source("a\u{2028}*"), [2]);

        self::assertSame("After line separator

GraphQL request (1:3)
1: a\u{2028}*
     ^
", FormattedError::printError($error));
    }

    /** @runInSeparateProcess */
    public function testPrintsErrorAfterManyLinesWithinBoundedMemory(): void
    {
        $error = new Error('After many lines', null, new Source(str_repeat("\n", 600000) . '*'), [600000]);
        ini_set('memory_limit', (string) (memory_get_usage() + 16 * 1024 * 1024));

        self::assertSame('After many lines

GraphQL request (600001:1)
600000: 
600001: *
        ^
', FormattedError::printError($error));
    }

    public function testPrintsInvalidUtf8AsQuestionMarkUnderAnySubstituteCharacter(): void
    {
        $substituteCharacter = mb_substitute_character();
        mb_substitute_character('none');

        try {
            $error = new Error('Invalid byte', null, new Source("{ a\xffb }"), [3]);

            self::assertSame('Invalid byte

GraphQL request (1:4)
1: { a?b }
      ^
', FormattedError::printError($error));
        } finally {
            mb_substitute_character($substituteCharacter);
        }
    }

    /** @see it('prints minified documents') */
    public function testPrintsMinifiedDocuments(): void
    {
        $minifiedSource = new Source(
            'query SomeMinifiedQueryWithErrorInside($foo:String!=FIRST_ERROR_HERE$bar:String){someField(foo:$foo bar:$bar baz:SECOND_ERROR_HERE){fieldA fieldB{fieldC fieldD...on THIRD_ERROR_HERE}}}'
        );

        $firstError = new Error('First', null, $minifiedSource, [self::positionOf($minifiedSource, 'FIRST_ERROR_HERE')]);
        self::assertSame(
            <<<'TXT'
            First

            GraphQL request (1:53)
            1: query SomeMinifiedQueryWithErrorInside($foo:String!=FIRST_ERROR_HERE$bar:String)
                                                                   ^
             : {someField(foo:$foo bar:$bar baz:SECOND_ERROR_HERE){fieldA fieldB{fieldC fieldD.

            TXT,
            FormattedError::printError($firstError)
        );

        $secondError = new Error('Second', null, $minifiedSource, [self::positionOf($minifiedSource, 'SECOND_ERROR_HERE')]);
        self::assertSame(
            <<<'TXT'
            Second

            GraphQL request (1:114)
            1: query SomeMinifiedQueryWithErrorInside($foo:String!=FIRST_ERROR_HERE$bar:String)
             : {someField(foo:$foo bar:$bar baz:SECOND_ERROR_HERE){fieldA fieldB{fieldC fieldD.
                                                ^
             : ..on THIRD_ERROR_HERE}}}

            TXT,
            FormattedError::printError($secondError)
        );

        $thirdError = new Error('Third', null, $minifiedSource, [self::positionOf($minifiedSource, 'THIRD_ERROR_HERE')]);
        self::assertSame(
            <<<'TXT'
            Third

            GraphQL request (1:166)
            1: query SomeMinifiedQueryWithErrorInside($foo:String!=FIRST_ERROR_HERE$bar:String)
             : {someField(foo:$foo bar:$bar baz:SECOND_ERROR_HERE){fieldA fieldB{fieldC fieldD.
             : ..on THIRD_ERROR_HERE}}}
                    ^

            TXT,
            FormattedError::printError($thirdError)
        );
    }

    /** @see it('prints minified locations at 80-character boundaries') */
    public function testPrintsMinifiedLocationsAt80CharacterBoundaries(): void
    {
        $source = new Source(str_repeat('a', 80) . str_repeat('b', 80) . str_repeat('c', 40));

        foreach ([80 => str_repeat('b', 80), 160 => str_repeat('c', 40)] as $column => $nextLine) {
            $lines = explode("\n", FormattedError::printError(new Error('Boundary', null, $source, [$column - 1])));
            self::assertSame(str_repeat(' ', 82) . '^', $lines[count($lines) - 3]);
            self::assertSame(" : {$nextLine}", $lines[count($lines) - 2]);
        }
    }

    /** @see it('prints minified locations just after 80-character boundaries') */
    public function testPrintsMinifiedLocationsJustAfter80CharacterBoundaries(): void
    {
        $source = new Source(str_repeat('a', 80) . str_repeat('b', 80) . str_repeat('c', 80) . str_repeat('d', 40));

        foreach ([81 => str_repeat('b', 80), 161 => str_repeat('c', 80)] as $column => $previousLine) {
            $lines = explode("\n", FormattedError::printError(new Error('Boundary', null, $source, [$column - 1])));
            self::assertSame(" : {$previousLine}", $lines[count($lines) - 4]);
            self::assertSame('   ^', $lines[count($lines) - 3]);
        }
    }

    /** @see it('prints EOF after the final minified chunk') */
    public function testPrintsEOFAfterTheFinalMinifiedChunk(): void
    {
        $source = new Source(str_repeat('a', 80) . str_repeat('b', 80));

        self::assertSame(
            implode("\n", [
                'End of file',
                '',
                'GraphQL request (1:161)',
                '1: ' . str_repeat('a', 80),
                ' : ' . str_repeat('b', 80),
                str_repeat(' ', 83) . '^',
                '',
            ]),
            FormattedError::printError(new Error('End of file', null, $source, [160]))
        );
    }

    public function testPrintsErrorEarlyInLongLineWithoutTheRestOfTheLine(): void
    {
        $source = new Source('{ ' . str_repeat('a', 500000) . ' }');
        $printed = FormattedError::printError(new Error('Early', null, $source, [0]));

        self::assertSame(
            implode("\n", [
                'Early',
                '',
                'GraphQL request (1:1)',
                '1: { ' . str_repeat('a', 78),
                '   ^',
                ' : ' . str_repeat('a', 80),
                '',
            ]),
            $printed
        );
    }

    protected static function positionOf(Source $source, string $needle): int
    {
        $position = strpos($source->body, $needle);
        self::assertIsInt($position);

        return $position;
    }
}
