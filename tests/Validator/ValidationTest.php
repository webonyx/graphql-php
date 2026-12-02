<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use GraphQL\Language\Parser;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\CustomValidationRule;
use GraphQL\Validator\ValidationAborted;
use GraphQL\Validator\ValidationContext;

final class ValidationTest extends ValidatorTestCase
{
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

    public function testLimitsErrorsToOneHundredByDefault(): void
    {
        $fields = implode(' ', array_map(static fn (int $i): string => "unknownField{$i}", range(1, 150)));

        $errors = DocumentValidator::validate(self::getTestSchema(), Parser::parse("{ {$fields} }"));

        self::assertCount(101, $errors);
        self::assertSame('Too many validation errors, error limit reached. Validation aborted.', $errors[100]->getMessage());
    }
}
