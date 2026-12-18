<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Utils\BuildSchema;
use GraphQL\Utils\TypeInfo;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\Rules\CustomValidationRule;
use GraphQL\Validator\Rules\NoUndefinedVariables;
use GraphQL\Validator\Rules\NoUnusedFragments;
use GraphQL\Validator\Rules\NoUnusedVariables;
use GraphQL\Validator\Rules\ValidationRule;
use GraphQL\Validator\Rules\VariablesInAllowedPosition;
use GraphQL\Validator\ValidationAborted;
use GraphQL\Validator\ValidationContext;

final class ValidationTest extends ValidatorTestCase
{
    private const FRAGMENT_CHAIN_LENGTH = 300;

    // Validate: Supports full validation

    /** @see it('validates queries') */
    public function testValidatesQueries(): void
    {
        $this->expectPassesCompleteValidation('
          query {
            catOrDog {
              ... on Cat {
                furColor
              }
              ... on Dog {
                isHousetrained
              }
            }
          }
        ');
    }

    public function testPassesValidationWithEmptyRules(): void
    {
        $query = '{invalid}';

        $expectedError = [
            'message' => 'Cannot query field "invalid" on type "QueryRoot". Did you mean "invalidArg"?',
            'locations' => [['line' => 1, 'column' => 2]],
        ];
        $this->expectFailsCompleteValidation($query, [$expectedError]);
        $this->expectValid(self::getTestSchema(), [], $query);
    }

    // Validate: Limit maximum number of validation errors

    private const UNKNOWN_FIELDS_QUERY = '
      {
        firstUnknownField
        secondUnknownField
        thirdUnknownField
      }
    ';

    /** @see it('when maxErrors is equal to number of errors') */
    public function testReturnsAllErrorsWhenMaxErrorsEqualsNumberOfErrors(): void
    {
        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::UNKNOWN_FIELDS_QUERY, ['noLocation' => true]),
            null,
            null,
            ['maxErrors' => 3]
        );

        self::assertSame(
            [
                ['message' => 'Cannot query field "firstUnknownField" on type "QueryRoot".'],
                ['message' => 'Cannot query field "secondUnknownField" on type "QueryRoot".'],
                ['message' => 'Cannot query field "thirdUnknownField" on type "QueryRoot".'],
            ],
            array_map([FormattedError::class, 'createFromException'], $errors)
        );
    }

    /** @see it('when maxErrors is less than number of errors') */
    public function testAbortsWhenMaxErrorsIsLessThanNumberOfErrors(): void
    {
        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::UNKNOWN_FIELDS_QUERY, ['noLocation' => true]),
            null,
            null,
            ['maxErrors' => 2]
        );

        self::assertSame(
            [
                ['message' => 'Cannot query field "firstUnknownField" on type "QueryRoot".'],
                ['message' => 'Cannot query field "secondUnknownField" on type "QueryRoot".'],
                ['message' => 'Too many validation errors, error limit reached. Validation aborted.'],
            ],
            array_map([FormattedError::class, 'createFromException'], $errors)
        );
    }

    public function testAbortsAtFirstErrorWhenMaxErrorsIsNegative(): void
    {
        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::UNKNOWN_FIELDS_QUERY, ['noLocation' => true]),
            null,
            null,
            ['maxErrors' => -1]
        );

        self::assertSame(
            [['message' => 'Too many validation errors, error limit reached. Validation aborted.']],
            array_map([FormattedError::class, 'createFromException'], $errors)
        );
    }

    /** @see it('passthrough exceptions from rules') */
    public function testPassesThroughExceptionsFromRules(): void
    {
        $customRule = new CustomValidationRule('CustomRule', static fn (): array => [
            'Field' => static function (): void {
                throw new \Exception('Error from custom rule!');
            },
        ]);

        $this->expectExceptionObject(new \Exception('Error from custom rule!'));
        DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::UNKNOWN_FIELDS_QUERY, ['noLocation' => true]),
            [$customRule],
            null,
            ['maxErrors' => 1]
        );
    }

    public function testAddsAbortErrorOnceWhenRuleSwallowsAbort(): void
    {
        $swallowingRule = new CustomValidationRule('SwallowingRule', static fn (ValidationContext $context): array => [
            'Field' => static function () use ($context): void {
                try {
                    $context->reportError(new Error('Field error.'));
                } catch (ValidationAborted $e) {
                }
            },
        ]);

        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::UNKNOWN_FIELDS_QUERY),
            [$swallowingRule],
            null,
            ['maxErrors' => 1]
        );

        self::assertSame(
            ['Field error.', 'Too many validation errors, error limit reached. Validation aborted.'],
            array_map(static fn (Error $error): string => $error->getMessage(), $errors)
        );
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff */
    public function testAbortsRepeatedFragmentWork(): void
    {
        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::operationsSpreadingDistinctFragmentsAndOneLargeFragment()),
            [new NoUnusedVariables()]
        );

        self::assertSame(['Fragment work limit reached. Validation aborted.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }

    public function testRaisesFragmentWorkLimitWithMaxFragmentWork(): void
    {
        $errors = DocumentValidator::validate(
            self::getTestSchema(),
            Parser::parse(self::operationsSpreadingDistinctFragmentsAndOneLargeFragment()),
            [new NoUnusedVariables()],
            null,
            ['maxFragmentWork' => 200000]
        );

        self::assertSame([], $errors);
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-8vf2-xc29-jgjh */
    public function testSharesFragmentClosureOfOperationsSpreadingSameFragments(): void
    {
        self::assertSame([], self::validateOperationsSpreadingFragmentChain('s'));
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-8vf2-xc29-jgjh */
    public function testAbortsVariableUsagesOfOperationsSpreadingFragmentChain(): void
    {
        self::assertSame(['Fragment work limit reached. Validation aborted.'], self::validateOperationsSpreadingFragmentChain('s(a: $v)'));
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-8vf2-xc29-jgjh */
    public function testSpendsFragmentWorkOnCachedFragmentClosureLookups(): void
    {
        $lookupPerOperationRule = new class extends ValidationRule {
            public function getVisitor(QueryValidationContext $context): array
            {
                return [
                    NodeKind::OPERATION_DEFINITION => static function (OperationDefinitionNode $operation) use ($context): void {
                        $context->getRecursivelyReferencedFragments($operation);
                    },
                ];
            }
        };
        $operations = str_repeat('{ ...F1 } ', self::FRAGMENT_CHAIN_LENGTH);

        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { s(a: Int): String }'),
            Parser::parse($operations . self::fragmentChain('s'), ['recursionLimit' => 0]),
            [$lookupPerOperationRule]
        );

        self::assertSame(['Fragment work limit reached. Validation aborted.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }

    public function testRejectsErrorsAfterFragmentWorkLimit(): void
    {
        $context = new QueryValidationContext(self::getTestSchema(), Parser::parse('{ dog { name } }'), new TypeInfo(self::getTestSchema()), ['maxFragmentWork' => 0]);
        try {
            $context->spendFragmentWork(1);
        } catch (ValidationAborted $e) {
        }

        $this->expectException(ValidationAborted::class);
        $context->reportError(new Error('Field error.'));
    }

    public function testPassesWhenFragmentWorkEqualsMaxFragmentWork(): void
    {
        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { s: String }'),
            Parser::parse('{ ...F } fragment F on Query { s }'),
            [new NoUnusedFragments()],
            null,
            ['maxFragmentWork' => 2]
        );

        self::assertSame([], $errors);
    }

    public function testRejectsFragmentWorkAfterAbort(): void
    {
        $context = new QueryValidationContext(self::getTestSchema(), Parser::parse('{ dog { name } }'), new TypeInfo(self::getTestSchema()), ['maxFragmentWork' => 1]);
        try {
            $context->spendFragmentWork(2);
        } catch (ValidationAborted $e) {
        }

        $this->expectException(ValidationAborted::class);
        $context->spendFragmentWork(1);
    }

    public function testRejectsFieldComparisonWorkAfterAbort(): void
    {
        $context = new QueryValidationContext(self::getTestSchema(), Parser::parse('{ dog { name } }'), new TypeInfo(self::getTestSchema()), ['maxFragmentWork' => 0]);
        try {
            $context->spendFragmentWork(1);
        } catch (ValidationAborted $e) {
        }

        $this->expectException(ValidationAborted::class);
        $context->spendFieldComparisonWork(1);
    }

    public function testRejectsFieldConflictsAfterAbort(): void
    {
        $context = new QueryValidationContext(self::getTestSchema(), Parser::parse('{ dog { name } }'), new TypeInfo(self::getTestSchema()), ['maxFragmentWork' => 0]);
        try {
            $context->spendFragmentWork(1);
        } catch (ValidationAborted $e) {
        }

        $this->expectException(ValidationAborted::class);
        $context->countFieldConflict([]);
    }

    /**
     * @throws \Exception
     *
     * @return list<string>
     */
    private static function validateOperationsSpreadingFragmentChain(string $selection): array
    {
        $operations = str_repeat('query ($v: Int) { s(a: $v) ...F1 } ', self::FRAGMENT_CHAIN_LENGTH);

        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { s(a: Int): String }'),
            Parser::parse($operations . self::fragmentChain($selection), ['recursionLimit' => 0]),
            [new NoUnusedFragments(), new NoUnusedVariables(), new NoUndefinedVariables(), new VariablesInAllowedPosition()]
        );

        return array_map(static fn (Error $error): string => $error->getMessage(), $errors);
    }

    private static function fragmentChain(string $selection): string
    {
        $fragments = array_map(
            static fn (int $i): string => "fragment F{$i} on Query { {$selection} ...F" . ($i + 1) . ' }',
            range(1, self::FRAGMENT_CHAIN_LENGTH - 1)
        );
        $last = self::FRAGMENT_CHAIN_LENGTH;

        return implode(' ', $fragments) . " fragment F{$last} on Query { {$selection} }";
    }

    /** @see it('validates operation with description and variable descriptions') */
    public function testValidatesOperationWithDescriptionAndVariableDescriptions(): void
    {
        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { field(a: Int, b: String): String }'),
            Parser::parse('
              "Operation description"
              query myQuery(
                "Variable a description"
                $a: Int,
                """Variable b
              multiline description"""
                $b: String
              ) {
                field(a: $a, b: $b)
                ...F
              }

              "Fragment description"
              fragment F on Query { other: field }
            ')
        );

        self::assertSame([], $errors);
    }

    public function testLimitsErrorsToOneHundredByDefault(): void
    {
        $fields = implode(' ', array_map(static fn (int $i): string => "unknownField{$i}", range(1, 150)));

        $errors = DocumentValidator::validate(self::getTestSchema(), Parser::parse("{ {$fields} }"));

        self::assertCount(101, $errors);
        self::assertSame('Too many validation errors, error limit reached. Validation aborted.', $errors[100]->getMessage());
    }
}
