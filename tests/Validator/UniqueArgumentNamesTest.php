<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Language\SourceLocation;
use GraphQL\Tests\ErrorHelper;
use GraphQL\Validator\Rules\UniqueArgumentNames;

/**
 * @phpstan-import-type ErrorArray from ErrorHelper
 */
final class UniqueArgumentNamesTest extends ValidatorTestCase
{
    // Validate: Unique argument names

    /** @see it('no arguments on field') */
    public function testNoArgumentsOnField(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field
      }
        '
        );
    }

    /** @see it('no arguments on directive') */
    public function testNoArgumentsOnDirective(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive
      }
        '
        );
    }

    /** @see it('argument on field') */
    public function testArgumentOnField(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg: "value")
      }
        '
        );
    }

    /** @see it('argument on directive') */
    public function testArgumentOnDirective(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive(arg: "value")
      }
        '
        );
    }

    /** @see it('same argument on two fields') */
    public function testSameArgumentOnTwoFields(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        one: field(arg: "value")
        two: field(arg: "value")
      }
        '
        );
    }

    /** @see it('same argument on field and directive') */
    public function testSameArgumentOnFieldAndDirective(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg: "value") @directive(arg: "value")
      }
        '
        );
    }

    /** @see it('same argument on two directives') */
    public function testSameArgumentOnTwoDirectives(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive1(arg: "value") @directive2(arg: "value")
      }
        '
        );
    }

    /** @see it('multiple field arguments') */
    public function testMultipleFieldArguments(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg1: "value", arg2: "value", arg3: "value")
      }
        '
        );
    }

    /** @see it('multiple directive arguments') */
    public function testMultipleDirectiveArguments(): void
    {
        $this->expectPassesRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive(arg1: "value", arg2: "value", arg3: "value")
      }
        '
        );
    }

    /** @see it('duplicate field arguments') */
    public function testDuplicateFieldArguments(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg1: "value", arg1: "value")
      }
        ',
            [$this->duplicateArg('arg1', 3, 15, 3, 30)]
        );
    }

    /**
     * @param int ...$lineColumns line and column of each occurrence, in pairs
     *
     * @phpstan-return ErrorArray
     */
    private function duplicateArg(string $argName, int ...$lineColumns): array
    {
        $locations = [];
        for ($i = 0; $i < count($lineColumns); $i += 2) {
            $locations[] = new SourceLocation($lineColumns[$i], $lineColumns[$i + 1]);
        }

        return ErrorHelper::create(
            UniqueArgumentNames::duplicateArgMessage($argName),
            $locations
        );
    }

    /** @see it('many duplicate field arguments') */
    public function testManyDuplicateFieldArguments(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg1: "value", arg1: "value", arg1: "value")
      }
        ',
            [$this->duplicateArg('arg1', 3, 15, 3, 30, 3, 45)]
        );
    }

    /** @see it('duplicate directive arguments') */
    public function testDuplicateDirectiveArguments(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive(arg1: "value", arg1: "value")
      }
        ',
            [$this->duplicateArg('arg1', 3, 26, 3, 41)]
        );
    }

    /** @see it('many duplicate directive arguments') */
    public function testManyDuplicateDirectiveArguments(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field @directive(arg1: "value", arg1: "value", arg1: "value")
      }
        ',
            [$this->duplicateArg('arg1', 3, 26, 3, 41, 3, 56)]
        );
    }

    public function testManyDuplicateFieldArgumentsWithDifferentNames(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg1: "value", arg2: "value", arg2: "value", arg1: "value", arg1: "value")
      }
        ',
            [
                $this->duplicateArg('arg1', 3, 15, 3, 60, 3, 75),
                $this->duplicateArg('arg2', 3, 30, 3, 45),
            ]
        );
    }

    public function testDuplicateArgumentsOnFieldAndItsDirectives(): void
    {
        $this->expectFailsRule(
            new UniqueArgumentNames(),
            '
      {
        field(arg1: "value", arg1: "value", arg1: "value") @directive(arg1: "value", arg1: "value", arg1: "value")
      }
        ',
            [
                // The directive is left before the field, so its error comes first.
                $this->duplicateArg('arg1', 3, 71, 3, 86, 3, 101),
                $this->duplicateArg('arg1', 3, 15, 3, 30, 3, 45),
            ]
        );
    }
}
