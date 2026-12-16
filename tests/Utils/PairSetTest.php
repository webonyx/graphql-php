<?php declare(strict_types=1);

namespace GraphQL\Tests\Utils;

use GraphQL\Utils\PairSet;
use PHPUnit\Framework\TestCase;

final class PairSetTest extends TestCase
{
    public function testIgnoresPairOrder(): void
    {
        $pairSet = new PairSet();
        $pairSet->add('a', 'b', false);
        $pairSet->add('d', 'c', false);

        self::assertTrue($pairSet->has('b', 'a', false));
        self::assertTrue($pairSet->has('c', 'd', false));
        self::assertFalse($pairSet->has('a', 'c', true));
    }

    public function testIgnoresPairOrderOfNumericStrings(): void
    {
        $pairSet = new PairSet();
        $pairSet->add('1e1', '10', false);

        self::assertTrue($pairSet->has('10', '1e1', false));
    }

    public function testHasMutuallyExclusivePairOnlyWhenAskedForExclusive(): void
    {
        $pairSet = new PairSet();
        $pairSet->add('a', 'b', true);

        self::assertTrue($pairSet->has('b', 'a', true));
        self::assertFalse($pairSet->has('b', 'a', false));
    }

    public function testHasNonExclusivePairAlsoWhenAskedForExclusive(): void
    {
        $pairSet = new PairSet();
        $pairSet->add('a', 'b', false);

        self::assertTrue($pairSet->has('b', 'a', true));
    }

    public function testOverwritesExclusivityInEitherOrder(): void
    {
        $pairSet = new PairSet();
        $pairSet->add('a', 'b', true);
        $pairSet->add('b', 'a', false);

        self::assertTrue($pairSet->has('a', 'b', false));
    }
}
