<?php declare(strict_types=1);

namespace GraphQL\Type\Definition;

use GraphQL\Error\Error;

/**
 * Counts the fields, fragments and merged keys one look-ahead visits, see ResolveInfo::MAX_LOOK_AHEAD_FIELDS.
 */
class LookAheadCounter
{
    protected int $count = 0;

    protected int $maxFields;

    public function __construct(int $maxFields = ResolveInfo::MAX_LOOK_AHEAD_FIELDS)
    {
        $this->maxFields = $maxFields;
    }

    /** @throws Error */
    public function countVisit(): void
    {
        ++$this->count;
        if ($this->count > $this->maxFields) {
            throw new Error("Look-ahead exceeded the maximum number of fields: {$this->maxFields}.");
        }
    }

    /**
     * Counts every entry of a reused selection, an array with an integer first key as one.
     * Only argument values have integer keys, GraphQL names are never numeric.
     *
     * @param array<mixed> $selection
     *
     * @throws Error
     */
    public function countSelection(array $selection): void
    {
        foreach ($selection as $entry) {
            $this->countVisit();
            if (is_array($entry) && ! is_int(array_key_first($entry))) {
                $this->countSelection($entry);
            }
        }
    }
}
