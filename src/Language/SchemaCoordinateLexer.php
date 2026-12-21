<?php declare(strict_types=1);

namespace GraphQL\Language;

use GraphQL\Error\SyntaxError;

/**
 * Lexes a schema coordinate, which unlike a document can not contain ignored tokens such as whitespace or comments.
 *
 * https://spec.graphql.org/September2025/#sec-Schema-Coordinates
 *
 * @see \GraphQL\Tests\Language\SchemaCoordinateLexerTest
 */
class SchemaCoordinateLexer extends Lexer
{
    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readToken(Token $prev): Token
    {
        if ($prev->kind === Token::SOF) {
            $this->assertValidUTF8();
        }

        $position = $this->position;
        $col = 1 + $position;

        if ($position >= $this->source->length) {
            return new Token(Token::EOF, $position, $position, $this->line, $col, $prev);
        }

        [$char, $code] = $this->readChar();
        switch ($char) {
            case Token::DOT:
            case Token::PAREN_L:
            case Token::PAREN_R:
            case Token::COLON:
            case Token::AT:
                $this->moveStringCursor(1, 1);

                return new Token($char, $position, $position + 1, $this->line, $col, $prev);
        }

        if (preg_match('/^[_A-Za-z]$/', $char) === 1) {
            return $this->readName($this->line, $col, $prev);
        }

        throw new SyntaxError($this->source, $position, $this->unexpectedCharacterMessage($code));
    }
}
