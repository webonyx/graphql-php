<?php declare(strict_types=1);

namespace GraphQL\Language;

/**
 * Represents a range of characters represented by a lexical token
 * within a Source.
 *
 * @see \GraphQL\Tests\Language\TokenTest
 */
class Token
{
    // Each kind of token.
    public const SOF = '<SOF>';
    public const EOF = '<EOF>';
    public const BANG = '!';
    public const DOLLAR = '$';
    public const AMP = '&';
    public const PAREN_L = '(';
    public const PAREN_R = ')';
    public const SPREAD = '...';
    public const COLON = ':';
    public const EQUALS = '=';
    public const AT = '@';
    public const BRACKET_L = '[';
    public const BRACKET_R = ']';
    public const BRACE_L = '{';
    public const PIPE = '|';
    public const BRACE_R = '}';
    public const NAME = 'Name';
    public const INT = 'Int';
    public const FLOAT = 'Float';
    public const STRING = 'String';
    public const BLOCK_STRING = 'BlockString';
    public const COMMENT = 'Comment';

    /** The kind of Token (see one of constants above). */
    public string $kind;

    /** The character offset at which this Node begins. */
    public int $start;

    /** The character offset at which this Node ends. */
    public int $end;

    /** The 1-indexed line number on which this Token appears. */
    public int $line;

    /** The 1-indexed column number at which this Token begins. */
    public int $column;

    public ?string $value;

    /**
     * Tokens exist as nodes in a double-linked-list amongst all tokens
     * including ignored tokens. <SOF> is always the first node and <EOF>
     * the last.
     */
    public ?Token $prev;

    public ?Token $next = null;

    /**
     * Tokens listed by an outer token's serialization, which therefore omit their links.
     *
     * @var array<int, \WeakReference<Token>>
     */
    private static array $pendingTokens = [];

    public function __construct(string $kind, int $start, int $end, int $line, int $column, ?Token $previous = null, ?string $value = null)
    {
        $this->kind = $kind;
        $this->start = $start;
        $this->end = $end;
        $this->line = $line;
        $this->column = $column;
        $this->prev = $previous;
        $this->value = $value;
    }

    public function getDescription(): string
    {
        return $this->kind
            . ($this->value === null
                ? ''
                : " \"{$this->value}\"");
    }

    /**
     * @return array{
     *   kind: string,
     *   start: int,
     *   end: int,
     *   line: int,
     *   column: int,
     *   value: string|null,
     *   prev?: Token,
     *   next?: Token,
     *   prevTokens?: list<Token>,
     *   nextTokens?: list<Token>,
     * }
     */
    public function __serialize(): array
    {
        $data = [
            'kind' => $this->kind,
            'start' => $this->start,
            'end' => $this->end,
            'line' => $this->line,
            'column' => $this->column,
            'value' => $this->value,
        ];

        if ($this->prev !== null && $this->prev->next !== $this) {
            $data['prev'] = $this->prev;
        }
        if ($this->next !== null && $this->next->prev !== $this) {
            $data['next'] = $this->next;
        }

        $id = spl_object_id($this);
        if (isset(self::$pendingTokens[$id]) && self::$pendingTokens[$id]->get() === $this) {
            unset(self::$pendingTokens[$id]);

            return $data;
        }

        $seen = [$id => true];

        $prevTokens = $this->listPending('prev', $seen);
        if ($prevTokens !== []) {
            $data['prevTokens'] = $prevTokens;
        }

        $nextTokens = $this->listPending('next', $seen);
        if ($nextTokens !== []) {
            $data['nextTokens'] = $nextTokens;
        }

        return $data;
    }

    /**
     * A direct prev or next link is one-way, or comes from a document serialized before the token lists.
     *
     * @param array{
     *   kind: string,
     *   start: int,
     *   end: int,
     *   line: int,
     *   column: int,
     *   value: string|null,
     *   prev?: Token|null,
     *   next?: Token|null,
     *   prevTokens?: list<Token>,
     *   nextTokens?: list<Token>,
     * } $data
     */
    public function __unserialize(array $data): void
    {
        $this->kind = $data['kind'];
        $this->start = $data['start'];
        $this->end = $data['end'];
        $this->line = $data['line'];
        $this->column = $data['column'];
        $this->value = $data['value'];
        $this->prev ??= $data['prev'] ?? null;
        $this->next ??= $data['next'] ?? null;

        $current = $this;
        foreach ($data['prevTokens'] ?? [] as $prevToken) {
            $current->prev = $prevToken;
            $prevToken->next = $current;
            $current = $prevToken;
        }

        $current = $this;
        foreach ($data['nextTokens'] ?? [] as $nextToken) {
            $current->next = $nextToken;
            $nextToken->prev = $current;
            $current = $nextToken;
        }
    }

    /**
     * @param 'prev'|'next' $direction
     * @param array<int, true> $seen
     *
     * @return list<Token>
     */
    private function listPending(string $direction, array &$seen): array
    {
        $linkBack = $direction === 'prev'
            ? 'next'
            : 'prev';

        $tokens = [];
        $previous = $this;
        $current = $this->{$direction};
        while ($current !== null && $current->{$linkBack} === $previous) {
            $id = spl_object_id($current);
            if (isset($seen[$id])) {
                break;
            }
            $seen[$id] = true;

            self::$pendingTokens[$id] = \WeakReference::create($current);
            $tokens[] = $current;
            $previous = $current;
            $current = $current->{$direction};
        }

        return $tokens;
    }

    /**
     * @return array{
     *   kind: string,
     *   value: string|null,
     *   line: int,
     *   column: int,
     * }
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'value' => $this->value,
            'line' => $this->line,
            'column' => $this->column,
        ];
    }
}
