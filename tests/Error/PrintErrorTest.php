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
}
