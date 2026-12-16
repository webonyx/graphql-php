<?php declare(strict_types=1);

namespace GraphQL\Language;

class LocationCheckpoint
{
    public int $position;

    public int $line;

    public int $lineStartPosition;

    public int $byteOffset;

    public function __construct(int $position, int $line, int $lineStartPosition, int $byteOffset)
    {
        $this->position = $position;
        $this->line = $line;
        $this->lineStartPosition = $lineStartPosition;
        $this->byteOffset = $byteOffset;
    }
}
