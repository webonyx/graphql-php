<?php declare(strict_types=1);

namespace GraphQL\Utils;

/**
 * A way to keep track of pairs of things when the ordering of the pair does not matter.
 * Each pair is stored once, keyed by its lexically smaller member.
 */
class PairSet
{
    /** @var array<string, array<string, bool>> */
    private array $data = [];

    public function has(string $a, string $b, bool $areMutuallyExclusive): bool
    {
        $result = strcmp($a, $b) < 0
            ? $this->data[$a][$b] ?? null
            : $this->data[$b][$a] ?? null;
        if ($result === null) {
            return false;
        }

        // areMutuallyExclusive being false is a superset of being true,
        // hence if we want to know if this PairSet "has" these two with no
        // exclusivity, we have to ensure it was added as such.
        if ($areMutuallyExclusive === false) {
            return $result === false;
        }

        return true;
    }

    public function add(string $a, string $b, bool $areMutuallyExclusive): void
    {
        if (strcmp($a, $b) < 0) {
            $this->data[$a][$b] = $areMutuallyExclusive;
        } else {
            $this->data[$b][$a] = $areMutuallyExclusive;
        }
    }
}
