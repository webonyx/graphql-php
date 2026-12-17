<?php declare(strict_types=1);

namespace GraphQL\Language;

use GraphQL\Error\SyntaxError;
use GraphQL\Utils\Utils;

/**
 * A lexer is a stateful stream generator, it returns the next token in the Source when advanced.
 * Assuming the source is valid, the final returned token will be EOF, after which the lexer will repeatedly return the same EOF token whenever called.
 *
 * Algorithm is O(N) both on memory and time.
 *
 * @phpstan-import-type ParserOptions from Parser
 *
 * @see \GraphQL\Tests\Language\LexerTest
 */
class Lexer
{
    // https://spec.graphql.org/October2021/#sec-Punctuators
    protected const TOKEN_BANG = 33;
    protected const TOKEN_DOLLAR = 36;
    protected const TOKEN_AMP = 38;
    protected const TOKEN_PAREN_L = 40;
    protected const TOKEN_PAREN_R = 41;
    protected const TOKEN_DOT = 46;
    protected const TOKEN_COLON = 58;
    protected const TOKEN_EQUALS = 61;
    protected const TOKEN_AT = 64;
    protected const TOKEN_BRACKET_L = 91;
    protected const TOKEN_BRACKET_R = 93;
    protected const TOKEN_BRACE_L = 123;
    protected const TOKEN_PIPE = 124;
    protected const TOKEN_BRACE_R = 125;

    /**
     * Bytes that must be individually inspected while scanning a string body: the closing quote ("), the escape character (\), and all C0 control characters (0x00-0x1F) except TAB (0x09).
     * TAB is a legal, unescaped SourceCharacter per the GraphQL spec and is scanned through like any other ordinary character.
     */
    protected const STRING_STOP_BYTES = "\"\\\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0a\x0b\x0c\x0d\x0e\x0f\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f";

    /** Like self::STRING_STOP_BYTES, but without the line terminators a block string holds as is. */
    protected const BLOCK_STRING_STOP_BYTES = "\"\\\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0b\x0c\x0e\x0f\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f";

    /** Ignored single-byte characters that never start or end a line, so runs of them can be skipped in bulk. */
    protected const HORIZONTAL_WHITESPACE_BYTES = "\t ,";

    protected const HEX_DIGITS = '0123456789abcdefABCDEF';

    public Source $source;

    /** @phpstan-var ParserOptions */
    public array $options;

    /** The previously focused non-ignored token. */
    public Token $lastToken;

    /** The currently focused non-ignored token. */
    public Token $token;

    /** The (1-indexed) line containing the current token. */
    public int $line = 1;

    /** The character offset at which the current line begins. */
    public int $lineStart = 0;

    /** Current cursor position for UTF8 encoding of the source. */
    protected int $position = 0;

    /** Current cursor position for ASCII representation of the source. */
    protected int $byteStreamPosition = 0;

    /** @phpstan-param ParserOptions $options */
    public function __construct(Source $source, array $options = [])
    {
        $startOfFileToken = new Token(Token::SOF, 0, 0, 0, 0);

        $this->source = $source;
        $this->options = $options;
        $this->lastToken = $startOfFileToken;
        $this->token = $startOfFileToken;
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    public function advance(): Token
    {
        $this->lastToken = $this->token;

        return $this->token = $this->lookahead();
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    public function lookahead(): Token
    {
        $token = $this->token;
        if ($token->kind !== Token::EOF) {
            do {
                $token = $token->next ?? ($token->next = $this->readToken($token));
            } while ($token->kind === Token::COMMENT);
        }

        return $token;
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readToken(Token $prev): Token
    {
        if ($prev->kind === Token::SOF) {
            $this->assertValidUTF8();
        }

        $bodyLength = $this->source->length;

        $this->positionAfterWhitespace();
        $position = $this->position;

        $line = $this->line;
        $col = 1 + $position - $this->lineStart;

        if ($position >= $bodyLength) {
            return new Token(Token::EOF, $bodyLength, $bodyLength, $line, $col, $prev);
        }

        // Read next char and advance string cursor:
        [, $code, $bytes] = $this->readChar(true);

        switch ($code) {
            case self::TOKEN_BANG: // !
                return new Token(Token::BANG, $position, $position + 1, $line, $col, $prev);
            case 35: // #
                $this->moveStringCursor(-1, -1 * $bytes);

                return $this->readComment($line, $col, $prev);
            case self::TOKEN_DOLLAR: // $
                return new Token(Token::DOLLAR, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_AMP: // &
                return new Token(Token::AMP, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_PAREN_L: // (
                return new Token(Token::PAREN_L, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_PAREN_R: // )
                return new Token(Token::PAREN_R, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_DOT: // .
                [, $charCode1] = $this->readChar(true);
                [, $charCode2] = $this->readChar(true);

                if ($charCode1 === self::TOKEN_DOT && $charCode2 === self::TOKEN_DOT) {
                    return new Token(Token::SPREAD, $position, $position + 3, $line, $col, $prev);
                }

                break;
            case self::TOKEN_COLON: // :
                return new Token(Token::COLON, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_EQUALS: // =
                return new Token(Token::EQUALS, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_AT: // @
                return new Token(Token::AT, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_BRACKET_L: // [
                return new Token(Token::BRACKET_L, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_BRACKET_R: // ]
                return new Token(Token::BRACKET_R, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_BRACE_L: // {
                return new Token(Token::BRACE_L, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_PIPE: // |
                return new Token(Token::PIPE, $position, $position + 1, $line, $col, $prev);
            case self::TOKEN_BRACE_R: // }
                return new Token(Token::BRACE_R, $position, $position + 1, $line, $col, $prev);
                // A-Z
            case 65:
            case 66:
            case 67:
            case 68:
            case 69:
            case 70:
            case 71:
            case 72:
            case 73:
            case 74:
            case 75:
            case 76:
            case 77:
            case 78:
            case 79:
            case 80:
            case 81:
            case 82:
            case 83:
            case 84:
            case 85:
            case 86:
            case 87:
            case 88:
            case 89:
            case 90:
                // _
            case 95:
                // a-z
            case 97:
            case 98:
            case 99:
            case 100:
            case 101:
            case 102:
            case 103:
            case 104:
            case 105:
            case 106:
            case 107:
            case 108:
            case 109:
            case 110:
            case 111:
            case 112:
            case 113:
            case 114:
            case 115:
            case 116:
            case 117:
            case 118:
            case 119:
            case 120:
            case 121:
            case 122:
                return $this->moveStringCursor(-1, -1 * $bytes)
                    ->readName($line, $col, $prev);
                // -
            case 45:
                // 0-9
            case 48:
            case 49:
            case 50:
            case 51:
            case 52:
            case 53:
            case 54:
            case 55:
            case 56:
            case 57:
                return $this->moveStringCursor(-1, -1 * $bytes)
                    ->readNumber($line, $col, $prev);
                // "
            case 34:
                [, $nextCode] = $this->readChar();
                [, $nextNextCode] = $this->moveStringCursor(1, 1)
                    ->readChar();

                if ($nextCode === 34 && $nextNextCode === 34) {
                    return $this->moveStringCursor(-2, (-1 * $bytes) - 1)
                        ->readBlockString($line, $col, $prev);
                }

                return $this->moveStringCursor(-2, (-1 * $bytes) - 1)
                    ->readString($line, $col, $prev);
        }

        throw new SyntaxError($this->source, $position, $this->unexpectedCharacterMessage($code));
    }

    /** @throws SyntaxError */
    protected function assertValidUTF8(): void
    {
        $body = $this->source->body;
        if (mb_check_encoding($body, 'UTF-8')) {
            return;
        }

        $scrubbedBody = mb_scrub($body, 'UTF-8');
        $invalidByteOffset = strspn($body ^ $scrubbedBody, "\0");
        $invalidByte = strtoupper(bin2hex($body[$invalidByteOffset]));
        $validPrefix = substr($body, 0, $invalidByteOffset);

        throw new SyntaxError($this->source, mb_strlen($validPrefix, 'UTF-8'), "Invalid UTF-8 byte: 0x{$invalidByte}");
    }

    /** @throws \JsonException */
    protected function unexpectedCharacterMessage(?int $code): string
    {
        // SourceCharacter
        if ($code < 0x0020 && $code !== 0x0009 && $code !== 0x000A && $code !== 0x000D) {
            return 'Cannot contain the invalid character ' . Utils::printCharCode($code);
        }

        if ($code === 39) {
            return 'Unexpected single quote character (\'), did you mean to use a double quote (")?';
        }

        return 'Cannot parse the unexpected character ' . Utils::printCharCode($code) . '.';
    }

    /**
     * Reads an alphanumeric + underscore name from the source.
     *
     * [_A-Za-z][_0-9A-Za-z]*
     */
    protected function readName(int $line, int $col, Token $prev): Token
    {
        $start = $this->position;
        $body = $this->source->body;
        $length = strspn($body, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_', $this->byteStreamPosition);
        $value = substr($body, $this->byteStreamPosition, $length);
        $this->moveStringCursor($length, $length);

        return new Token(
            Token::NAME,
            $start,
            $this->position,
            $line,
            $col,
            $prev,
            $value
        );
    }

    /**
     * Reads a number token from the source file, either a float or an int depending on whether a decimal point appears.
     *
     * Int:   -?(0|[1-9][0-9]*)
     * Float: -?(0|[1-9][0-9]*)(\.[0-9]+)?((E|e)(+|-)?[0-9]+)?
     *
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readNumber(int $line, int $col, Token $prev): Token
    {
        $value = '';
        $start = $this->position;
        [$char, $code] = $this->readChar();

        $isFloat = false;

        if ($code === 45) { // -
            $value .= $char;
            [$char, $code] = $this->moveStringCursor(1, 1)->readChar();
        }

        // guard against leading zero's
        if ($code === 48) { // 0
            $value .= $char;
            [$char, $code] = $this->moveStringCursor(1, 1)->readChar();

            if ($code >= 48 && $code <= 57) {
                throw new SyntaxError($this->source, $this->position, 'Invalid number, unexpected digit after 0: ' . Utils::printCharCode($code));
            }
        } else {
            $value .= $this->readDigits();
            [$char, $code] = $this->readChar();
        }

        if ($code === 46) { // .
            $isFloat = true;
            $this->moveStringCursor(1, 1);

            $value .= $char;
            $value .= $this->readDigits();
            [$char, $code] = $this->readChar();
        }

        if ($code === 69 || $code === 101) { // E e
            $isFloat = true;
            $value .= $char;
            [$char, $code] = $this->moveStringCursor(1, 1)->readChar();

            if ($code === 43 || $code === 45) { // + -
                $value .= $char;
                $this->moveStringCursor(1, 1);
            }

            $value .= $this->readDigits();
            [$char, $code] = $this->readChar();
        }

        // Numbers cannot be followed by . or NameStart
        if ($code === self::TOKEN_DOT || ($code >= 65 && $code <= 90) || $code === 95 || ($code >= 97 && $code <= 122)) {
            throw new SyntaxError($this->source, $this->position, 'Invalid number, expected digit but got: ' . Utils::printCharCode($code));
        }

        return new Token(
            $isFloat ? Token::FLOAT : Token::INT,
            $start,
            $this->position,
            $line,
            $col,
            $prev,
            $value
        );
    }

    /**
     * Returns string with all digits + changes current string cursor position to point to the first char after digits.
     *
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readDigits(): string
    {
        [$char, $code] = $this->readChar();

        if ($code >= 48 && $code <= 57) { // 0 - 9
            $value = '';

            do {
                $value .= $char;
                [$char, $code] = $this->moveStringCursor(1, 1)->readChar();
            } while ($code >= 48 && $code <= 57); // 0 - 9

            return $value;
        }

        if ($this->position > $this->source->length - 1) {
            $code = null;
        }

        throw new SyntaxError($this->source, $this->position, 'Invalid number, expected digit but got: ' . Utils::printCharCode($code));
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readString(int $line, int $col, Token $prev): Token
    {
        $start = $this->position;

        // Skip leading quote
        $this->moveStringCursor(1, 1);

        // Bulk-scan runs of bytes that need no special handling via strcspn() (a single native call) instead of decoding/validating one UTF-8 character at a time.
        //
        // The stop-byte set includes ASCII control characters (0x00-0x1F), not just backslash/quote/line-terminators.
        // This is because assertValidStringCharacterCode() must still reject most of them.
        // See self::STRING_STOP_BYTES for details on the excluded TAB (0x09).

        $body = $this->source->body;
        $bodyLength = strlen($body);
        $value = '';

        while (true) {
            $byteStart = $this->byteStreamPosition;
            $runLength = strcspn($body, self::STRING_STOP_BYTES, $byteStart);

            if ($runLength > 0) {
                $chunk = substr($body, $byteStart, $runLength);
                $value .= $chunk;
                // $this->position counts decoded characters, not bytes: use mb_strlen() to get the codepoint count for multi-byte UTF-8 content.
                $this->position += mb_strlen($chunk, 'UTF-8');
                $this->byteStreamPosition = $byteStart + $runLength;
            }

            $bytePos = $this->byteStreamPosition;
            if ($bytePos >= $bodyLength) {
                break; // EOF mid-string
            }

            $code = ord($body[$bytePos]);

            if ($code === 34) { // Closing Quote (")
                $this->moveStringCursor(1, 1);

                return new Token(
                    Token::STRING,
                    $start,
                    $this->position,
                    $line,
                    $col,
                    $prev,
                    $value
                );
            }

            if ($code === 10 || $code === 13) { // LineTerminator
                break;
            }

            // Any other control character reaching here must be invalid (TAB, the only legal one, is excluded from the stop-byte set).
            $this->assertValidStringCharacterCode($code, $this->position);

            // $code === 92 (\), i.e. an escape sequence.
            $this->moveStringCursor(1, 1);
            [, $code] = $this->readChar(true);

            // null means EOF; checked separately since switch is not a strict comparison.
            if ($code === null) {
                break;
            }

            switch ($code) {
                case 34:
                    $value .= '"';
                    break;
                case 47:
                    $value .= '/';
                    break;
                case 92:
                    $value .= '\\';
                    break;
                case 98:
                    $value .= chr(8); // \b (backspace)
                    break;
                case 102:
                    $value .= "\f";
                    break;
                case 110:
                    $value .= "\n";
                    break;
                case 114:
                    $value .= "\r";
                    break;
                case 116:
                    $value .= "\t";
                    break;
                case 117:
                    $value .= $this->readEscapedUnicode();
                    break;
                default:
                    $chr = Utils::chr($code);
                    throw new SyntaxError($this->source, $this->position - 1, "Invalid character escape sequence: \\{$chr}");
            }
        }

        throw new SyntaxError($this->source, $this->position, 'Unterminated string.');
    }

    /**
     * Reads the rest of a Unicode escape sequence after `\u`.
     *
     * @throws SyntaxError
     */
    protected function readEscapedUnicode(): string
    {
        $start = $this->position - 1;
        $body = $this->source->body;

        if (($body[$this->byteStreamPosition] ?? null) === '{') {
            return $this->readEscapedUnicodeVariableWidth($start);
        }

        $code = $this->read16BitHexCode($this->byteStreamPosition);
        if ($code === null) {
            [$hex] = $this->readChars(4);
            throw new SyntaxError($this->source, $start, "Invalid character escape sequence: \\u{$hex}");
        }

        $this->moveStringCursor(4, 4);

        if ($code < 0xD800 || $code > 0xDFFF) {
            return mb_chr($code, 'UTF-8');
        }

        // Supplementary characters can be written as a UTF-16 surrogate pair, like in JSON.
        if ($code > 0xDBFF) {
            $hex = substr($body, $this->byteStreamPosition - 4, 4);
            throw new SyntaxError($this->source, $start, "Invalid character escape sequence: \\u{$hex}");
        }

        $trailingCode = substr($body, $this->byteStreamPosition, 2) === '\\u'
            ? $this->read16BitHexCode($this->byteStreamPosition + 2)
            : null;
        if ($trailingCode === null || $trailingCode < 0xDC00 || $trailingCode > 0xDFFF) {
            [$utf16Continuation] = $this->readChars(6);
            throw new SyntaxError($this->source, $this->position - 5, "Invalid UTF-16 trailing surrogate: {$utf16Continuation}");
        }

        $this->moveStringCursor(6, 6);

        return mb_chr(0x10000 + (($code - 0xD800) << 10) + ($trailingCode - 0xDC00), 'UTF-8');
    }

    protected function read16BitHexCode(int $byteStreamPosition): ?int
    {
        if (strspn($this->source->body, self::HEX_DIGITS, $byteStreamPosition, 4) !== 4) {
            return null;
        }

        return (int) hexdec(substr($this->source->body, $byteStreamPosition, 4));
    }

    /**
     * Reads the rest of a Unicode escape sequence in braces, such as `\u{1F37A}`.
     *
     * @throws SyntaxError
     */
    protected function readEscapedUnicodeVariableWidth(int $start): string
    {
        $hexStart = $this->byteStreamPosition + 1;
        // graphql-js does not accept more than 8 digits either.
        $hexLength = strspn($this->source->body, self::HEX_DIGITS, $hexStart, 8);
        $hex = substr($this->source->body, $hexStart, $hexLength);
        [$closingBrace] = $this->readChar(false, $hexStart + $hexLength);

        if ($hexLength > 0 && $closingBrace === '}') {
            $code = hexdec($hex);
            $isSurrogate = $code >= 0xD800 && $code <= 0xDFFF;

            if (is_int($code) && $code <= 0x10FFFF && ! $isSurrogate) {
                $this->moveStringCursor($hexLength + 2, $hexLength + 2);

                return mb_chr($code, 'UTF-8');
            }
        }

        throw new SyntaxError($this->source, $start, "Invalid character escape sequence: \\u{{$hex}{$closingBrace}");
    }

    /**
     * Reads a block string token from the source file.
     *
     * """("?"?(\\"""|\\(?!=""")|[^"\\]))*"""
     *
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function readBlockString(int $line, int $col, Token $prev): Token
    {
        $start = $this->position;

        // Skip leading quotes
        $this->moveStringCursor(3, 3);

        $body = $this->source->body;
        $bodyLength = strlen($body);
        $value = '';

        while (true) {
            $byteStart = $this->byteStreamPosition;
            $runLength = strcspn($body, self::BLOCK_STRING_STOP_BYTES, $byteStart);

            if ($runLength > 0) {
                $run = substr($body, $byteStart, $runLength);
                $value .= $run;
                $runCharacterCount = mb_strlen($run, 'UTF-8');
                $this->moveStringCursor($runCharacterCount, $runLength);

                $lineTerminatorCount = substr_count($run, "\n") + substr_count($run, "\r") - substr_count($run, "\r\n");
                if ($lineTerminatorCount > 0) {
                    $this->line += $lineTerminatorCount;
                    $lastLineLength = strcspn(strrev($run), "\r\n");
                    $lastLine = substr($run, $runLength - $lastLineLength);
                    $this->lineStart = $this->position - mb_strlen($lastLine, 'UTF-8');
                }
            }

            $bytePosition = $this->byteStreamPosition;
            if ($bytePosition >= $bodyLength) {
                throw new SyntaxError($this->source, $this->position, 'Unterminated string.');
            }

            $stopByte = $body[$bytePosition];

            if ($stopByte === '"') {
                if (substr($body, $bytePosition, 3) === '"""') {
                    $this->moveStringCursor(3, 3);

                    return new Token(
                        Token::BLOCK_STRING,
                        $start,
                        $this->position,
                        $line,
                        $col,
                        $prev,
                        BlockString::dedentBlockStringLines($value)
                    );
                }

                $value .= '"';
                $this->moveStringCursor(1, 1);
            } elseif ($stopByte === '\\') {
                if (substr($body, $bytePosition + 1, 3) === '"""') {
                    $value .= '"""';
                    $this->moveStringCursor(4, 4);
                } else {
                    $value .= '\\';
                    $this->moveStringCursor(1, 1);
                }
            } else {
                $char = Utils::printCharCode(ord($stopByte));
                throw new SyntaxError($this->source, $this->position, "Invalid character within String: {$char}");
            }
        }
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    protected function assertValidStringCharacterCode(int $code, int $position): void
    {
        // SourceCharacter
        if ($code < 0x0020 && $code !== 0x0009) {
            $char = Utils::printCharCode($code);
            throw new SyntaxError($this->source, $position, "Invalid character within String: {$char}");
        }
    }

    /** Reads from body starting at startPosition until it finds a non-whitespace or commented character, then places cursor to the position of that character. */
    protected function positionAfterWhitespace(): void
    {
        $body = $this->source->body;

        while ($this->position < $this->source->length) {
            // Tab, space, and comma runs carry no line/column bookkeeping.
            // An entire run can therefore be consumed in one native scan instead of one readChar()/moveStringCursor() call per character.
            $run = strspn($body, self::HORIZONTAL_WHITESPACE_BYTES, $this->byteStreamPosition);
            if ($run > 0) {
                $this->moveStringCursor($run, $run);
            }

            [, $code, $bytes] = $this->readChar();

            if ($code === 0xFEFF) { // BOM
                $this->moveStringCursor(1, $bytes);
            } elseif ($code === 10) { // new line
                $this->moveStringCursor(1, $bytes);
                ++$this->line;
                $this->lineStart = $this->position;
            } elseif ($code === 13) { // carriage return
                [, $nextCode, $nextBytes] = $this->moveStringCursor(1, $bytes)->readChar();

                if ($nextCode === 10) { // lf after cr
                    $this->moveStringCursor(1, $nextBytes);
                }

                ++$this->line;
                $this->lineStart = $this->position;
            } else {
                break;
            }
        }
    }

    /**
     * Reads a comment token from the source file.
     *
     * #[\u0009\u0020-\uFFFF]*
     */
    protected function readComment(int $line, int $col, Token $prev): Token
    {
        $start = $this->position;
        $value = '';
        $bytes = 1;

        do {
            [$char, $code, $bytes] = $this->moveStringCursor(1, $bytes)->readChar();
            $value .= $char;
        } while (
            $code !== null
            // SourceCharacter but not LineTerminator
            && ($code > 0x001F || $code === 0x0009)
        );

        return new Token(
            Token::COMMENT,
            $start,
            $this->position,
            $line,
            $col,
            $prev,
            $value
        );
    }

    /**
     * Reads next UTF8Character from the byte stream, starting from $byteStreamPosition.
     *
     * @return array{string, int|null, int}
     */
    protected function readChar(bool $advance = false, ?int $byteStreamPosition = null): array
    {
        if ($byteStreamPosition === null) {
            $byteStreamPosition = $this->byteStreamPosition;
        }

        $code = null;
        $utf8char = '';
        $bytes = 0;
        $positionOffset = 0;

        if (isset($this->source->body[$byteStreamPosition])) {
            $ord = ord($this->source->body[$byteStreamPosition]);

            if ($ord < 128) {
                $bytes = 1;
            } elseif ($ord < 224) {
                $bytes = 2;
            } elseif ($ord < 240) {
                $bytes = 3;
            } else {
                $bytes = 4;
            }

            for ($pos = $byteStreamPosition; $pos < $byteStreamPosition + $bytes; ++$pos) {
                $utf8char .= $this->source->body[$pos];
            }

            $positionOffset = 1;
            $code = $bytes === 1
                ? $ord
                : Utils::ord($utf8char);
        }

        if ($advance) {
            $this->moveStringCursor($positionOffset, $bytes);
        }

        return [$utf8char, $code, $bytes];
    }

    /**
     * Reads next $numberOfChars UTF8 characters from the byte stream.
     *
     * @return array{string, int}
     */
    protected function readChars(int $charCount): array
    {
        $result = '';
        $totalBytes = 0;
        $byteOffset = $this->byteStreamPosition;

        for ($i = 0; $i < $charCount; ++$i) {
            [$char, $code, $bytes] = $this->readChar(false, $byteOffset);
            $totalBytes += $bytes;
            $byteOffset += $bytes;
            $result .= $char;
        }

        $this->moveStringCursor($charCount, $totalBytes);

        return [$result, $totalBytes];
    }

    /** Moves internal string cursor position. */
    protected function moveStringCursor(int $positionOffset, int $byteStreamOffset): self
    {
        $this->position += $positionOffset;
        $this->byteStreamPosition += $byteStreamOffset;

        return $this;
    }
}
