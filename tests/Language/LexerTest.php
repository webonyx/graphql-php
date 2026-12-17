<?php declare(strict_types=1);

namespace GraphQL\Tests\Language;

use DMS\PHPUnitExtensions\ArraySubset\ArraySubsetAsserts;
use GraphQL\Error\SyntaxError;
use GraphQL\Language\Lexer;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use GraphQL\Language\Token;
use GraphQL\Utils\Utils;
use PHPUnit\Framework\TestCase;

final class LexerTest extends TestCase
{
    use ArraySubsetAsserts;

    /** @see it('disallows uncommon control characters') */
    public function testDisallowsUncommonControlCharacters(): void
    {
        $this->expectSyntaxError(
            Utils::chr(0x0007),
            'Cannot contain the invalid character "\u0007"',
            self::loc(1, 1)
        );
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    private function expectSyntaxError(string $text, string $message, SourceLocation $location): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage($message);
        try {
            $this->lexOne($text);
        } catch (SyntaxError $error) {
            self::assertEquals([$location], $error->getLocations());

            throw $error;
        }
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    private function lexOne(string $body): Token
    {
        $lexer = new Lexer(new Source($body));

        return $lexer->advance();
    }

    private static function loc(int $line, int $column): SourceLocation
    {
        return new SourceLocation($line, $column);
    }

    /** @see it('accepts BOM header') */
    public function testAcceptsBomHeader(): void
    {
        $bom = Utils::chr(0xFEFF);
        $expected = [
            'kind' => Token::NAME,
            'start' => 2,
            'end' => 5,
            'value' => 'foo',
        ];

        self::assertArraySubset($expected, (array) $this->lexOne($bom . ' foo'));
    }

    /** @see it('records line and column') */
    public function testRecordsLineAndColumn(): void
    {
        $expected = [
            'kind' => Token::NAME,
            'start' => 8,
            'end' => 11,
            'line' => 4,
            'column' => 3,
            'value' => 'foo',
        ];
        self::assertArraySubset($expected, (array) $this->lexOne("\n \r\n \r  foo\n"));
    }

    /** @see it('skips whitespace and comments') */
    public function testSkipsWhitespacesAndComments(): void
    {
        $example1 = '

    foo


';
        $expected = [
            'kind' => Token::NAME,
            'start' => 6,
            'end' => 9,
            'value' => 'foo',
        ];
        self::assertArraySubset($expected, (array) $this->lexOne($example1));

        $example2 = '
    #comment
    foo#comment
';

        $expected = [
            'kind' => Token::NAME,
            'start' => 18,
            'end' => 21,
            'value' => 'foo',
        ];
        self::assertArraySubset($expected, (array) $this->lexOne($example2));

        $expected = [
            'kind' => Token::NAME,
            'start' => 3,
            'end' => 6,
            'value' => 'foo',
        ];

        $example3 = ',,,foo,,,';
        self::assertArraySubset($expected, (array) $this->lexOne($example3));

        self::assertArraySubset(
            [
                'kind' => Token::NAME,
                'value' => 'foo',
            ],
            (array) $this->lexOne("#comment with 2-byte ü and 4-byte 😀\nfoo")
        );
    }

    /** @see it('errors respect whitespace') */
    public function testErrorsRespectWhitespace(): void
    {
        $str = ''
            . "\n"
            . "\n"
            . "    ?\n"
            . "\n";

        try {
            $this->lexOne($str);
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $error) {
            self::assertSame(
                'Syntax Error: Cannot parse the unexpected character "?".' . "\n"
                . "\n"
                . "GraphQL request (3:5)\n"
                . "2: \n"
                . "3:     ?\n"
                . "       ^\n"
                . "4: \n",
                (string) $error
            );
        }
    }

    /** @see it('updates line numbers in error for file context') */
    public function testUpdatesLineNumbersInErrorForFileContext(): void
    {
        $str = ''
            . "\n"
            . "\n"
            . "     ?\n"
            . "\n";
        $source = new Source($str, 'foo.js', new SourceLocation(11, 12));

        try {
            $lexer = new Lexer($source);
            $lexer->advance();
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $error) {
            self::assertSame(
                'Syntax Error: Cannot parse the unexpected character "?".' . "\n"
                . "\n"
                . "foo.js (13:6)\n"
                . "12: \n"
                . "13:      ?\n"
                . "         ^\n"
                . "14: \n",
                (string) $error
            );
        }
    }

    public function testUpdatesColumnNumbersInErrorForFileContext(): void
    {
        $source = new Source('?', 'foo.js', new SourceLocation(1, 5));

        try {
            $lexer = new Lexer($source);
            $lexer->advance();
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $error) {
            self::assertSame(
                'Syntax Error: Cannot parse the unexpected character "?".' . "\n"
                . "\n"
                . "foo.js (1:5)\n"
                . '1:     ?' . "\n"
                . '       ^' . "\n",
                (string) $error
            );
        }
    }

    /** @see it('lexes strings') */
    public function testLexesStrings(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 8,
                'value' => 'simple',
            ],
            (array) $this->lexOne('"simple"')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 15,
                'value' => ' white space ',
            ],
            (array) $this->lexOne('" white space "')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 10,
                'value' => 'quote "',
            ],
            (array) $this->lexOne('"quote \\""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 25,
                'value' => 'escaped \n\r\b\t\f',
            ],
            (array) $this->lexOne('"escaped \\\\n\\\\r\\\\b\\\\t\\\\f"')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 16,
                'value' => 'slashes \\ \/',
            ],
            (array) $this->lexOne('"slashes \\\\ \\\\/"')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 13,
                'value' => 'unicode яуц',
            ],
            (array) $this->lexOne('"unicode яуц"')
        );

        $unicode = json_decode('"\u1234\u5678\u90AB\uCDEF"');
        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 34,
                'value' => 'unicode ' . $unicode,
            ],
            (array) $this->lexOne('"unicode \u1234\u5678\u90AB\uCDEF"')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 26,
                'value' => $unicode,
            ],
            (array) $this->lexOne('"\u1234\u5678\u90AB\uCDEF"')
        );

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 41,
                'value' => '𝕌𝕋𝔽-16',
            ],
            (array) $this->lexOne('"\ud835\udd4C\ud835\udd4B\ud835\udd3d-16"')
        );
    }

    /** @dataProvider unicodeEscapeSequences */
    public function testLexesUnicodeEscapeSequences(string $body, string $expectedValue): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => strlen($body),
                'value' => $expectedValue,
            ],
            (array) $this->lexOne($body)
        );
    }

    /** @return iterable<array{string, string}> */
    public static function unicodeEscapeSequences(): iterable
    {
        yield ['"unicode \\u{1234}\\u{5678}\\u{90AB}\\u{CDEF}"', "unicode \u{1234}\u{5678}\u{90AB}\u{CDEF}"];
        yield ['"string with unicode escape outside BMP \\u{1F600}"', "string with unicode escape outside BMP \u{1F600}"];
        yield ['"string with minimal unicode escape \\u{0}"', "string with minimal unicode escape \u{0}"];
        yield ['"string with maximal unicode escape \\u{10FFFF}"', "string with maximal unicode escape \u{10FFFF}"];
        yield ['"string with maximal minimal unicode escape \\u{00000000}"', "string with maximal minimal unicode escape \u{0}"];
        yield ['"string with unicode surrogate pair escape \\uD83D\\uDE00"', "string with unicode surrogate pair escape \u{1F600}"];
        yield ['"string with minimal surrogate pair escape \\uD800\\uDC00"', "string with minimal surrogate pair escape \u{10000}"];
        yield ['"string with maximal surrogate pair escape \\uDBFF\\uDFFF"', "string with maximal surrogate pair escape \u{10FFFF}"];
        yield ['"control characters \\u0000\\u0007\\u001B[0m"', "control characters \x00\x07\x1B[0m"];
    }

    public function testLexesStringSingleCharEscapeSequences(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 22,
                'value' => "\" / \x08 \f \n \r \t",
            ],
            (array) $this->lexOne('"\\" \\/ \\b \\f \\n \\r \\t"')
        );
    }

    public function testLexesStringsWithUnescapedTabCharacter(): void
    {
        $source = <<<'GRAPHQL'
        "before	after"
        GRAPHQL;

        self::assertArraySubset(
            [
                'kind' => Token::STRING,
                'start' => 0,
                'end' => 14,
                'value' => "before\tafter",
            ],
            (array) $this->lexOne($source)
        );
    }

    /** @see it('lexes block strings') */
    public function testLexesBlockString(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 12,
                'value' => 'simple',
            ],
            (array) $this->lexOne('"""simple"""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 19,
                'value' => ' white space ',
            ],
            (array) $this->lexOne('""" white space """')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 22,
                'value' => 'contains " quote',
            ],
            (array) $this->lexOne('"""contains " quote"""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 31,
                'value' => 'contains """ triplequote',
            ],
            (array) $this->lexOne('"""contains \\""" triplequote"""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 16,
                'value' => "multi\nline",
            ],
            (array) $this->lexOne("\"\"\"multi\nline\"\"\"")
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 28,
                'value' => "multi\nline\nnormalized",
            ],
            (array) $this->lexOne("\"\"\"multi\rline\r\nnormalized\"\"\"")
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 32,
                'value' => 'unescaped \\n\\r\\b\\t\\f\\u1234',
            ],
            (array) $this->lexOne('"""unescaped \\n\\r\\b\\t\\f\\u1234"""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 19,
                'value' => 'slashes \\\\ \\/',
            ],
            (array) $this->lexOne('"""slashes \\\\ \\/"""')
        );

        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 68,
                'value' => "spans\n  multiple\n    lines",
            ],
            (array) $this->lexOne('"""

        spans
          multiple
            lines

        """')
        );
    }

    public function testLexesBlockStringWithMultibyteCharacters(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 16,
                'value' => 'é😀 ünïcödé',
            ],
            (array) $this->lexOne('"""é😀 ünïcödé"""')
        );
    }

    public function testLexesBlockStringWithEscapedTripleQuoteBeforeClosingQuotes(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 10,
                'value' => '"""',
            ],
            (array) $this->lexOne('"""\\""""""')
        );
    }

    public function testLexesBlockStringWithQuotesAfterOpeningQuotes(): void
    {
        self::assertArraySubset(
            [
                'kind' => Token::BLOCK_STRING,
                'start' => 0,
                'end' => 9,
                'value' => '""a',
            ],
            (array) $this->lexOne('"""""a"""')
        );
    }

    public function testTracksLineAndColumnAfterBlockString(): void
    {
        $lexer = new Lexer(new Source("\"\"\"a\n\"\r\nü\"\"\" next"));
        $lexer->advance();

        self::assertArraySubset(
            [
                'kind' => Token::NAME,
                'start' => 13,
                'line' => 3,
                'column' => 6,
            ],
            (array) $lexer->advance()
        );
    }

    public function testCountsCarriageReturnAsLineTerminatorInBlockString(): void
    {
        $lexer = new Lexer(new Source("\"\"\"a\rb\r\nc\r\"\"\" next"));
        $lexer->advance();

        self::assertArraySubset(
            [
                'kind' => Token::NAME,
                'start' => 14,
                'line' => 4,
                'column' => 5,
            ],
            (array) $lexer->advance()
        );
    }

    /** @return iterable<array{string, string, SourceLocation}> */
    public static function reportsUsefulStringErrors(): iterable
    {
        yield ['"', 'Unterminated string.', self::loc(1, 2)];
        yield ['"no end quote', 'Unterminated string.', self::loc(1, 14)];
        yield ["'single quotes'", "Unexpected single quote character ('), did you mean to use a double quote (\")?", self::loc(1, 1)];
        yield ["\"contains unescaped \x07 control char\"", 'Invalid character within String: "\\u0007"', self::loc(1, 21)];
        yield ["\"null-byte is not \x00 end of file\"", 'Invalid character within String: "\\u0000"', self::loc(1, 19)];
        yield ['"multi' . "\n" . 'line"', 'Unterminated string.', self::loc(1, 7)];
        yield ['"multi
line"', 'Unterminated string.', self::loc(1, 7)];
        yield ['"bad esc \\', 'Unterminated string.', self::loc(1, 11)];
        yield ['"bad \\z esc"', 'Invalid character escape sequence: \\z', self::loc(1, 7)];
        yield ['"bad \\x esc"', 'Invalid character escape sequence: \\x', self::loc(1, 7)];
        yield ['"bad \\u1 esc"', 'Invalid character escape sequence: \\u1 es', self::loc(1, 7)];
        yield ['"bad \\u0XX1 esc"', 'Invalid character escape sequence: \\u0XX1', self::loc(1, 7)];
        yield ['"bad \\uXXXX esc"', 'Invalid character escape sequence: \\uXXXX', self::loc(1, 7)];
        yield ['"bad \\uFXXX esc"', 'Invalid character escape sequence: \\uFXXX', self::loc(1, 7)];
        yield ['"bad \\uXXXF esc"', 'Invalid character escape sequence: \\uXXXF', self::loc(1, 7)];
        yield ['"bad \\uD835"', 'Invalid UTF-16 trailing surrogate: ', self::loc(1, 13)];
        yield ['"bad \\uD835\\u1"', 'Invalid UTF-16 trailing surrogate: \\u1', self::loc(1, 13)];
        yield ['"bad \\uD835\\u1 esc"', 'Invalid UTF-16 trailing surrogate: \\u1 es', self::loc(1, 13)];
        yield ['"bad \\uD835uuFFFF esc"', 'Invalid UTF-16 trailing surrogate: uuFFFF', self::loc(1, 13)];
        yield ['"bad \\uD835\\u0XX1 esc"', 'Invalid UTF-16 trailing surrogate: \\u0XX1', self::loc(1, 13)];
        yield ['"bad \\uD835\\uXXXX esc"', 'Invalid UTF-16 trailing surrogate: \\uXXXX', self::loc(1, 13)];
        yield ['"bad \\uD835\\uFXXX esc"', 'Invalid UTF-16 trailing surrogate: \\uFXXX', self::loc(1, 13)];
        yield ['"bad \\uD835\\uXXXF esc"', 'Invalid UTF-16 trailing surrogate: \\uXXXF', self::loc(1, 13)];
        yield ['"bad \\u123X esc"', 'Invalid character escape sequence: \\u123X', self::loc(1, 7)];
        yield ['"bad \\uD83D\\u0041 esc"', 'Invalid UTF-16 trailing surrogate: \\u0041', self::loc(1, 13)];
        yield ['"bad \\uD83D\\uE000 esc"', 'Invalid UTF-16 trailing surrogate: \\uE000', self::loc(1, 13)];
        yield ['"bad low surrogate pair \\uD800\\uD800 esc"', 'Invalid UTF-16 trailing surrogate: \\uD800', self::loc(1, 32)];
        yield ['"bad high surrogate pair \\uDEAD\\uDEAD esc"', 'Invalid character escape sequence: \\uDEAD', self::loc(1, 27)];
        yield ['"bad surrogate \\uDEAD esc"', 'Invalid character escape sequence: \\uDEAD', self::loc(1, 17)];
        yield ['"bad surrogate \\u{DEAD} esc"', 'Invalid character escape sequence: \\u{DEAD}', self::loc(1, 17)];
        yield ['"cannot use braces for surrogate pair \\u{D83D}\\u{DE00} esc"', 'Invalid character escape sequence: \\u{D83D}', self::loc(1, 40)];
        yield ['"bad \\u{} esc"', 'Invalid character escape sequence: \\u{}', self::loc(1, 7)];
        yield ['"bad \\u{FXXX} esc"', 'Invalid character escape sequence: \\u{FX', self::loc(1, 7)];
        yield ['"bad \\u{FFFF esc"', 'Invalid character escape sequence: \\u{FFFF ', self::loc(1, 7)];
        yield ['"bad \\u{FFFF"', 'Invalid character escape sequence: \\u{FFFF"', self::loc(1, 7)];
        yield ['"bad \\u{FFFF', 'Invalid character escape sequence: \\u{FFFF', self::loc(1, 7)];
        yield ['"too high \\u{110000} esc"', 'Invalid character escape sequence: \\u{110000}', self::loc(1, 12)];
        yield ['"way too high \\u{12345678} esc"', 'Invalid character escape sequence: \\u{12345678}', self::loc(1, 16)];
        yield ['"too long \\u{000000000} esc"', 'Invalid character escape sequence: \\u{000000000', self::loc(1, 12)];
        yield ['"bad \\' . "\0" . ' esc"', 'Invalid character escape sequence: \\' . "\0", self::loc(1, 7)];
    }

    /**
     * @see          it('lex reports useful string errors')
     *
     * @dataProvider reportsUsefulStringErrors
     */
    public function testLexReportsUsefulStringErrors(string $str, string $expectedMessage, SourceLocation $location): void
    {
        $this->expectSyntaxError($str, $expectedMessage, $location);
    }

    /** @return iterable<array{string, string, SourceLocation}> */
    public static function reportsUsefulBlockStringErrors(): iterable
    {
        yield ['"""', 'Unterminated string.', self::loc(1, 4)];
        yield ['"""no end quote', 'Unterminated string.', self::loc(1, 16)];
        yield [
            '"""contains unescaped ' . json_decode('"\u0007"') . ' control char"""',
            'Invalid character within String: "\\u0007"',
            self::loc(1, 23),
        ];
        yield [
            '"""null-byte is not ' . json_decode('"\u0000"') . ' end of file"""',
            'Invalid character within String: "\\u0000"',
            self::loc(1, 21),
        ];
        yield ['"""é"', 'Unterminated string.', self::loc(1, 6)];
        yield ['"""a\\"""', 'Unterminated string.', self::loc(1, 9)];
        yield ["\"\"\"a\r\nü \x07\"\"\"", 'Invalid character within String: "\\u0007"', self::loc(2, 3)];
    }

    /**
     * @see          it('lex reports useful block string errors')
     *
     * @dataProvider reportsUsefulBlockStringErrors
     */
    public function testReportsUsefulBlockStringErrors(string $str, string $expectedMessage, SourceLocation $location): void
    {
        $this->expectSyntaxError($str, $expectedMessage, $location);
    }

    /** @see it('lexes numbers') */
    public function testLexesNumbers(): void
    {
        self::assertArraySubset(
            ['kind' => Token::INT, 'start' => 0, 'end' => 1, 'value' => '4'],
            (array) $this->lexOne('4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 5, 'value' => '4.123'],
            (array) $this->lexOne('4.123')
        );
        self::assertArraySubset(
            ['kind' => Token::INT, 'start' => 0, 'end' => 2, 'value' => '-4'],
            (array) $this->lexOne('-4')
        );
        self::assertArraySubset(
            ['kind' => Token::INT, 'start' => 0, 'end' => 1, 'value' => '9'],
            (array) $this->lexOne('9')
        );
        self::assertArraySubset(
            ['kind' => Token::INT, 'start' => 0, 'end' => 1, 'value' => '0'],
            (array) $this->lexOne('0')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 6, 'value' => '-4.123'],
            (array) $this->lexOne('-4.123')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 5, 'value' => '0.123'],
            (array) $this->lexOne('0.123')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 5, 'value' => '123e4'],
            (array) $this->lexOne('123e4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 5, 'value' => '123E4'],
            (array) $this->lexOne('123E4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 6, 'value' => '123e-4'],
            (array) $this->lexOne('123e-4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 6, 'value' => '123e+4'],
            (array) $this->lexOne('123e+4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 8, 'value' => '-1.123e4'],
            (array) $this->lexOne('-1.123e4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 8, 'value' => '-1.123E4'],
            (array) $this->lexOne('-1.123E4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 9, 'value' => '-1.123e-4'],
            (array) $this->lexOne('-1.123e-4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 9, 'value' => '-1.123e+4'],
            (array) $this->lexOne('-1.123e+4')
        );
        self::assertArraySubset(
            ['kind' => Token::FLOAT, 'start' => 0, 'end' => 11, 'value' => '-1.123e4567'],
            (array) $this->lexOne('-1.123e4567')
        );
    }

    /** @return iterable<array{string, string, SourceLocation}> */
    public static function reportsUsefulNumberErrors(): iterable
    {
        yield ['00', 'Invalid number, unexpected digit after 0: "0"', self::loc(1, 2)];
        yield ['+1', 'Cannot parse the unexpected character "+".', self::loc(1, 1)];
        yield ['1.', 'Invalid number, expected digit but got: <EOF>', self::loc(1, 3)];
        yield ['1.e1', 'Invalid number, expected digit but got: "e"', self::loc(1, 3)];
        yield ['.123', 'Cannot parse the unexpected character ".".', self::loc(1, 1)];
        yield ['1.A', 'Invalid number, expected digit but got: "A"', self::loc(1, 3)];
        yield ['-A', 'Invalid number, expected digit but got: "A"', self::loc(1, 2)];
        yield ['1.0e', 'Invalid number, expected digit but got: <EOF>', self::loc(1, 5)];
        yield ['1.0eA', 'Invalid number, expected digit but got: "A"', self::loc(1, 5)];
        yield ['1.2e3e', 'Invalid number, expected digit but got: "e"', self::loc(1, 6)];
        yield ['1.2e3.4', 'Invalid number, expected digit but got: "."', self::loc(1, 6)];
        yield ['1.23.4', 'Invalid number, expected digit but got: "."', self::loc(1, 5)];
        yield ['0xF1', 'Invalid number, expected digit but got: "x"', self::loc(1, 2)];
        yield ['0b10', 'Invalid number, expected digit but got: "b"', self::loc(1, 2)];
        yield ['123abc', 'Invalid number, expected digit but got: "a"', self::loc(1, 4)];
        yield ['1_234', 'Invalid number, expected digit but got: "_"', self::loc(1, 2)];
    }

    /**
     * @see          it('lex reports useful number errors')
     *
     * @dataProvider reportsUsefulNumberErrors
     */
    public function testReportsUsefulNumberErrors(string $str, string $expectedMessage, SourceLocation $location): void
    {
        $this->expectSyntaxError($str, $expectedMessage, $location);
    }

    /** @see it('lexes punctuation') */
    public function testLexesPunctuation(): void
    {
        self::assertArraySubset(
            ['kind' => Token::BANG, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('!')
        );
        self::assertArraySubset(
            ['kind' => Token::DOLLAR, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('$')
        );
        self::assertArraySubset(
            ['kind' => Token::AMP, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('&')
        );
        self::assertArraySubset(
            ['kind' => Token::PAREN_L, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('(')
        );
        self::assertArraySubset(
            ['kind' => Token::PAREN_R, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne(')')
        );
        self::assertArraySubset(
            ['kind' => Token::SPREAD, 'start' => 0, 'end' => 3, 'value' => null],
            (array) $this->lexOne('...')
        );
        self::assertArraySubset(
            ['kind' => Token::COLON, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne(':')
        );
        self::assertArraySubset(
            ['kind' => Token::EQUALS, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('=')
        );
        self::assertArraySubset(
            ['kind' => Token::AT, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('@')
        );
        self::assertArraySubset(
            ['kind' => Token::BRACKET_L, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('[')
        );
        self::assertArraySubset(
            ['kind' => Token::BRACKET_R, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne(']')
        );
        self::assertArraySubset(
            ['kind' => Token::BRACE_L, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('{')
        );
        self::assertArraySubset(
            ['kind' => Token::PIPE, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('|')
        );
        self::assertArraySubset(
            ['kind' => Token::BRACE_R, 'start' => 0, 'end' => 1, 'value' => null],
            (array) $this->lexOne('}')
        );
    }

    /** @return iterable<array{string, string, SourceLocation}> */
    public static function reportsUsefulUnknownCharErrors(): iterable
    {
        yield ['..', 'Cannot parse the unexpected character ".".', self::loc(1, 1)];
        yield ['?', 'Cannot parse the unexpected character "?".', self::loc(1, 1)];
        yield [json_decode('"\u203B"'), 'Cannot parse the unexpected character "\\u203b".', self::loc(1, 1)];
        yield [json_decode('"\u200b"'), 'Cannot parse the unexpected character "\\u200b".', self::loc(1, 1)];
    }

    /**
     * @see          it('lex reports useful unknown character error')
     *
     * @dataProvider reportsUsefulUnknownCharErrors
     */
    public function testReportsUsefulUnknownCharErrors(string $str, string $expectedMessage, SourceLocation $location): void
    {
        $this->expectSyntaxError($str, $expectedMessage, $location);
    }

    /** @return iterable<array{string, string, SourceLocation}> */
    public static function reportsInvalidUTF8(): iterable
    {
        yield 'in name position' => ["\xFF", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 1)];
        yield 'in string' => ["\"a\xFFbcd\"", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 3)];
        yield 'after multibyte character' => ["\"ä\xC3x\"", 'Invalid UTF-8 byte: 0xC3', self::loc(1, 3)];
        yield 'truncated at end' => ["\"ab\xE2\x82", 'Invalid UTF-8 byte: 0xE2', self::loc(1, 4)];
        yield 'encoded surrogate' => ["\"\xED\xA0\x80\"", 'Invalid UTF-8 byte: 0xED', self::loc(1, 2)];
        yield 'overlong encoding' => ["\"\xC0\xAF\"", 'Invalid UTF-8 byte: 0xC0', self::loc(1, 2)];
        yield 'in block string' => ["\"\"\"\xFF\"\"\"", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 4)];
        yield 'in comment' => ["# \xFF\nfoo", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 3)];
        yield 'after the first token' => ["foo\n  \"\xFF\"", 'Invalid UTF-8 byte: 0xFF', self::loc(2, 4)];
        yield 'after a line with a multibyte character' => ["# ä\nxx\xFF", 'Invalid UTF-8 byte: 0xFF', self::loc(2, 3)];
        yield 'after BOM' => ["\u{FEFF}\xFF", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 2)];
        yield 'first of two' => ["\"a\xFEb\xFF\"", 'Invalid UTF-8 byte: 0xFE', self::loc(1, 3)];
        yield 'after long multibyte prefix' => ['"' . str_repeat('€', 2000) . "\xFF\"", 'Invalid UTF-8 byte: 0xFF', self::loc(1, 2002)];
    }

    /** @dataProvider reportsInvalidUTF8 */
    public function testReportsInvalidUTF8(string $str, string $expectedMessage, SourceLocation $location): void
    {
        $this->expectSyntaxError($str, $expectedMessage, $location);
    }

    /** @see it('lex reports useful information for dashes in names') */
    public function testReportsUsefulDashesInfo(): void
    {
        $q = 'a-b';
        $lexer = new Lexer(new Source($q));
        self::assertArraySubset(
            ['kind' => Token::NAME, 'start' => 0, 'end' => 1, 'value' => 'a'],
            (array) $lexer->advance()
        );

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Syntax Error: Invalid number, expected digit but got: "b"');
        try {
            $lexer->advance();
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $error) {
            self::assertEquals([self::loc(1, 3)], $error->getLocations());

            throw $error;
        }
    }

    /** @see it('produces double linked list of tokens, including comments') */
    public function testDoubleLinkedList(): void
    {
        $lexer = new Lexer(new Source('{
      #comment
      field
    }'));

        $startToken = $lexer->token;
        do {
            $endToken = $lexer->advance();
            // Lexer advances over ignored comment tokens to make writing parsers easier, but will include them in the linked list result.
            self::assertNotSame('Comment', $endToken->kind);
        } while ($endToken->kind !== '<EOF>');

        self::assertEquals(null, $startToken->prev);
        self::assertEquals(null, $endToken->next);

        $tokens = [];
        for ($tok = $startToken; $tok; $tok = $tok->next) {
            if ($tokens !== []) {
                // Tokens are double-linked, prev should point to last seen token.
                self::assertSame($tokens[count($tokens) - 1], $tok->prev);
            }

            $tokens[] = $tok;
        }

        self::assertSame(
            [
                '<SOF>',
                '{',
                'Comment',
                'Name',
                '}',
                '<EOF>',
            ],
            array_map(
                static fn (Token $tok): string => $tok->kind,
                $tokens
            )
        );
    }
}
