<?php declare(strict_types=1);

namespace GraphQL\Tests\Language;

use GraphQL\Error\SyntaxError;
use GraphQL\Language\SchemaCoordinateLexer;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use GraphQL\Language\Token;
use PHPUnit\Framework\TestCase;

/**
 * @see describe('SchemaCoordinateLexer', () => {
 */
final class SchemaCoordinateLexerTest extends TestCase
{
    /** @see it('tracks a schema coordinate') */
    public function testTracksASchemaCoordinate(): void
    {
        $lexer = new SchemaCoordinateLexer(new Source('Name.field(arg:)'));

        $tokens = [];
        while (($token = $lexer->advance())->kind !== Token::EOF) {
            $tokens[] = [$token->kind, $token->value, $token->start, $token->end, $token->line, $token->column];
        }

        self::assertSame([
            [Token::NAME, 'Name', 0, 4, 1, 1],
            [Token::DOT, null, 4, 5, 1, 5],
            [Token::NAME, 'field', 5, 10, 1, 6],
            [Token::PAREN_L, null, 10, 11, 1, 11],
            [Token::NAME, 'arg', 11, 14, 1, 12],
            [Token::COLON, null, 14, 15, 1, 15],
            [Token::PAREN_R, null, 15, 16, 1, 16],
        ], $tokens);
        self::assertSame($lexer->token, $lexer->advance(), 'Repeats the last token');
    }

    /**
     * @see it('forbids ignored tokens')
     * @see it('lex reports a useful syntax errors')
     *
     * @dataProvider unexpectedCharacters
     */
    public function testForbidsIgnoredTokensAndOtherCharacters(string $coordinate, string $message, int $column): void
    {
        $lexer = new SchemaCoordinateLexer(new Source($coordinate));

        try {
            do {
                $token = $lexer->advance();
            } while ($token->kind !== Token::EOF);
            self::fail('Expected a syntax error.');
        } catch (SyntaxError $error) {
            self::assertSame("Syntax Error: {$message}", $error->getMessage());
            self::assertEquals([new SourceLocation(1, $column)], $error->getLocations());
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function unexpectedCharacters(): iterable
    {
        yield 'line terminator' => ["\nName.field", 'Cannot parse the unexpected character "\n".', 1];
        yield 'space' => ['Foo .bar', 'Cannot parse the unexpected character " ".', 4];
        yield 'comma' => ['Foo.bar,', 'Cannot parse the unexpected character ",".', 8];
        yield 'comment' => ['# foo', 'Cannot parse the unexpected character "#".', 1];
        yield 'byte order mark' => ["\u{FEFF}Name", 'Cannot parse the unexpected character "\ufeff".', 1];
        yield 'letter outside of names' => ['é', 'Cannot parse the unexpected character "\ue9".', 1];
        yield 'invalid UTF-8' => ["Foo.\xFF", 'Invalid UTF-8 byte: 0xFF', 5];
    }
}
