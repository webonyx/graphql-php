<?php declare(strict_types=1);

namespace GraphQL\Language;

class Source
{
    public string $body;

    public int $length;

    public string $name;

    public SourceLocation $locationOffset;

    protected const LOCATION_CHECKPOINT_INTERVAL = 1024;

    protected const MAX_UTF8_BYTES_PER_CHARACTER = 4;

    protected const LINE_TERMINATOR_PATTERN = "/\r\n|[\n\r]/";

    protected ?string $checkpointedBody = null;

    protected ?string $scrubbedInvalidBody = null;

    protected int $scannedLength = 0;

    /** @var non-empty-list<LocationCheckpoint> */
    protected array $locationCheckpoints;

    /**
     * A representation of source input to GraphQL.
     *
     * `name` and `locationOffset` are optional. They are useful for clients who
     * store GraphQL documents in source files; for example, if the GraphQL input
     * starts at line 40 in a file named Foo.graphql, it might be useful for name to
     * be "Foo.graphql" and location to be `{ line: 40, column: 0 }`.
     * line and column in locationOffset are 1-indexed
     */
    public function __construct(string $body, ?string $name = null, ?SourceLocation $location = null)
    {
        $this->body = $body;
        $this->length = mb_strlen($body, 'UTF-8');
        $this->name = $name === '' || $name === null
            ? 'GraphQL request'
            : $name;
        $this->locationOffset = $location ?? new SourceLocation(1, 1);
    }

    public function getLocation(int $position): SourceLocation
    {
        $this->syncLocationStateWithBody();

        $positionInBody = max(0, min($position, $this->scannedLength));
        $checkpointIndex = intdiv($positionInBody, self::LOCATION_CHECKPOINT_INTERVAL);
        while (count($this->locationCheckpoints) <= $checkpointIndex) {
            $this->appendLocationCheckpoint();
        }

        $checkpoint = $this->locationCheckpoints[$checkpointIndex];
        $location = $this->advanceLocation($checkpoint, $positionInBody - $checkpoint->position);

        return new SourceLocation($location->line, $position - $location->lineStartPosition + 1);
    }

    /** Returns the text of the given 1-indexed line without its terminator, or null past the last line. */
    public function getLine(int $line): ?string
    {
        if ($line < 1) {
            return null;
        }

        $this->syncLocationStateWithBody();

        $lastCheckpoint = end($this->locationCheckpoints);
        while ($lastCheckpoint->line < $line && $lastCheckpoint->position < $this->scannedLength) {
            $this->appendLocationCheckpoint();
            $lastCheckpoint = end($this->locationCheckpoints);
        }

        $low = 0;
        $high = count($this->locationCheckpoints) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($this->locationCheckpoints[$middle]->line < $line) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        $checkpoint = $this->locationCheckpoints[$low];

        $currentLine = $checkpoint->line;
        $lineStart = $checkpoint->byteOffset;

        while ($currentLine < $line) {
            if (preg_match(self::LINE_TERMINATOR_PATTERN, $this->scannedBody(), $match, \PREG_OFFSET_CAPTURE, $lineStart) !== 1) {
                return null;
            }
            $lineStart = $match[0][1] + strlen($match[0][0]);
            ++$currentLine;
        }

        $lineEnd = preg_match(self::LINE_TERMINATOR_PATTERN, $this->scannedBody(), $match, \PREG_OFFSET_CAPTURE, $lineStart) === 1
            ? $match[0][1]
            : strlen($this->scannedBody());

        return substr($this->scannedBody(), $lineStart, $lineEnd - $lineStart);
    }

    protected function syncLocationStateWithBody(): void
    {
        $bodyChanged = $this->checkpointedBody !== $this->body;
        $this->checkpointedBody = $this->body;
        if (! $bodyChanged) {
            return;
        }

        $this->scrubbedInvalidBody = mb_check_encoding($this->body, 'UTF-8')
            ? null
            : $this->scrubWithQuestionMarks($this->body);
        $this->scannedLength = mb_strlen($this->scannedBody(), 'UTF-8');
        $this->locationCheckpoints = [new LocationCheckpoint(0, 1, 0, 0)];
    }

    protected function scannedBody(): string
    {
        return $this->scrubbedInvalidBody ?? $this->body;
    }

    protected function scrubWithQuestionMarks(string $body): string
    {
        $substituteCharacter = mb_substitute_character();
        mb_substitute_character(0x3F);
        $scrubbedBody = mb_scrub($body, 'UTF-8');
        mb_substitute_character($substituteCharacter);

        return $scrubbedBody;
    }

    protected function appendLocationCheckpoint(): void
    {
        $lastCheckpoint = end($this->locationCheckpoints);
        $this->locationCheckpoints[] = $this->advanceLocation($lastCheckpoint, self::LOCATION_CHECKPOINT_INTERVAL);
    }

    protected function advanceLocation(LocationCheckpoint $from, int $characterCount): LocationCheckpoint
    {
        $bytesCoveringSegment = substr($this->scannedBody(), $from->byteOffset, self::MAX_UTF8_BYTES_PER_CHARACTER * $characterCount);
        $segment = mb_substr($bytesCoveringSegment, 0, $characterCount, 'UTF-8');
        $segmentEnd = $from->byteOffset + strlen($segment);

        $completedSegment = substr($segment, -1) === "\r" && substr($this->scannedBody(), $segmentEnd, 1) === "\n"
            ? substr($segment, 0, -1)
            : $segment;
        $line = $from->line
            + substr_count($completedSegment, "\n")
            + substr_count($completedSegment, "\r")
            - substr_count($completedSegment, "\r\n");

        $lineStartPosition = $from->lineStartPosition;
        $lastLineLength = strcspn(strrev($completedSegment), "\r\n");
        if ($lastLineLength < strlen($completedSegment)) {
            $lineStartPosition = $from->position + mb_strlen(substr($completedSegment, 0, strlen($completedSegment) - $lastLineLength), 'UTF-8');
        }

        return new LocationCheckpoint($from->position + $characterCount, $line, $lineStartPosition, $segmentEnd);
    }
}
