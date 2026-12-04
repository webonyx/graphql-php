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
     * Tokens listed by an outer token's serialization, with the link that points back toward it.
     *
     * @var array<int, array{\WeakReference<Token>, 'prev'|'next'}>
     */
    private static array $pendingLinks = [];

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

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        $data = \Closure::bind(fn (): array => get_object_vars($this), $this, static::class)();
        unset($data['prev'], $data['next']);

        $id = spl_object_id($this);
        $pending = self::$pendingLinks[$id] ?? null;
        if ($pending !== null && $pending[0]->get() === $this) {
            unset(self::$pendingLinks[$id]);

            // The listing token is already serialized, so linking back keeps nesting flat.
            $linkBack = $pending[1];
            $data[$linkBack] = $linkBack === 'prev'
                ? $this->prev
                : $this->next;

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

    /** @param array<string, mixed> $data */
    public function __unserialize(array $data): void
    {
        /** @var list<Token> $prevTokens */
        $prevTokens = $data['prevTokens'] ?? [];
        /** @var list<Token> $nextTokens */
        $nextTokens = $data['nextTokens'] ?? [];
        unset($data['prevTokens'], $data['nextTokens']);

        \Closure::bind(function () use ($data): void {
            foreach ($data as $property => $value) {
                $this->{$property} = $value; // @phpstan-ignore property.dynamicName
            }
        }, $this, static::class)();

        $this->prev ??= null;

        $current = $this;
        foreach ($prevTokens as $prevToken) {
            $current->prev = $prevToken;
            $prevToken->next = $current;
            $current = $prevToken;
        }

        $current = $this;
        foreach ($nextTokens as $nextToken) {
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
        $current = $this->{$direction};
        while ($current !== null) {
            $id = spl_object_id($current);
            if (isset($seen[$id])) {
                break;
            }
            $seen[$id] = true;

            self::$pendingLinks[$id] = [\WeakReference::create($current), $linkBack];
            $tokens[] = $current;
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
