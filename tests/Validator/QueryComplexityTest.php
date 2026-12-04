<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Error\Error;
use GraphQL\GraphQL;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Parser;
use GraphQL\Language\SourceLocation;
use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Introspection;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\CustomValidationRule;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\ValidationContext;

final class QueryComplexityTest extends QuerySecurityTestCase
{
    private static QueryComplexity $rule;

    public function testSimpleQueries(): void
    {
        $query = 'query MyQuery { human { firstName } }';

        $this->assertDocumentValidators($query, 2, 3);
    }

    /**
     * @throws \Exception
     * @throws \GraphQL\Error\SyntaxError
     */
    private function assertDocumentValidators(string $query, int $queryComplexity, int $startComplexity): void
    {
        for ($maxComplexity = $startComplexity; $maxComplexity >= 0; --$maxComplexity) {
            $positions = [];

            if ($maxComplexity < $queryComplexity && $maxComplexity !== QueryComplexity::DISABLED) {
                $positions = [self::createFormattedError($maxComplexity, $queryComplexity)];
            }

            $this->assertDocumentValidator($query, $maxComplexity, $positions);
        }
    }

    public function testInlineFragmentQueries(): void
    {
        $query = 'query MyQuery { human { ... on Human { firstName } } }';

        $this->assertDocumentValidators($query, 2, 3);
    }

    /** @dataProvider inlineFragmentComplexityFunctionProvider */
    public function testAppliesComplexityFunctionInsideInlineFragment(string $query): void
    {
        $this->assertDocumentValidator($query, 11, [self::createFormattedError(11, 12)]);
    }

    /** @return iterable<array{string}> */
    public static function inlineFragmentComplexityFunctionProvider(): iterable
    {
        yield 'without type condition' => ['query { human { ... { dogs { name } } } }'];
        yield 'with type condition' => ['query { human { ... on Human { dogs { name } } } }'];
    }

    public function testTypelessInlineFragmentQueries(): void
    {
        $query = 'query MyQuery { human { ... { firstName } } }';

        $this->assertDocumentValidators($query, 2, 3);
    }

    public function testFragmentQueries(): void
    {
        $query = 'query MyQuery { human { ...F1 } } fragment F1 on Human { firstName}';

        $this->assertDocumentValidators($query, 2, 3);
    }

    /** @dataProvider fragmentQueriesOnRootProvider */
    public function testFragmentQueriesOnRoot(string $query): void
    {
        $this->assertDocumentValidators($query, 12, 13);
    }

    /** @return iterable<array<string>> */
    public static function fragmentQueriesOnRootProvider(): iterable
    {
        yield ['fragment humanFragment on QueryRoot { human { dogs { name } } } query { ...humanFragment }'];
        yield ['query { ...humanFragment } fragment humanFragment on QueryRoot { human { dogs { name } } }'];
    }

    /** @dataProvider fragmentFanOutProvider */
    public function testComputesFragmentSpreadOnce(string $query, int $complexity): void
    {
        $this->assertDocumentValidator($query, 1000, [self::createFormattedError(1000, $complexity)]);
    }

    /** @return iterable<array{string, int}> */
    public static function fragmentFanOutProvider(): iterable
    {
        yield 'exact' => ['query { ...F12 } ' . self::fragmentFanOut(12, 'QueryRoot', 'human { firstName }'), 33554432];
        yield 'saturates instead of overflowing' => ['query { ...F40 } ' . self::fragmentFanOut(40, 'QueryRoot', 'human { firstName }'), PHP_INT_MAX];
        yield 'skips complexity function above the limit' => ['query { human { dogs { ...F12 } } } ' . self::fragmentFanOut(12, 'Dog', 'name'), 16777217];
        yield 'skips overflowing complexity function' => ['query { human { dogs { ...F40 } } } ' . self::fragmentFanOut(40, 'Dog', 'name'), PHP_INT_MAX];
    }

    public function testCountsNegativeComplexityAsZero(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'credit' => [
                        'type' => Type::string(),
                        'complexity' => static fn (): int => -100,
                    ],
                    'cost' => Type::string(),
                ],
            ]),
        ]);

        $errors = DocumentValidator::validate($schema, Parser::parse('{ credit a: cost b: cost }'), [new QueryComplexity(1)]);

        self::assertSame([QueryComplexity::maxQueryComplexityErrorMessage(1, 2)], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }

    public function testAliasesQueries(): void
    {
        $query = 'query MyQuery { thomas: human(name: "Thomas") { firstName } jeremy: human(name: "Jeremy") { firstName } }';

        $this->assertDocumentValidators($query, 4, 5);
    }

    public function testCustomComplexityQueries(): void
    {
        $query = 'query MyQuery { human { dogs { name } } }';

        $this->assertDocumentValidators($query, 12, 13);
    }

    public function testCustomComplexityWithArgsQueries(): void
    {
        $query = 'query MyQuery { human { dogs(name: "Root") { name } } }';

        $this->assertDocumentValidators($query, 3, 4);
    }

    public function testCustomComplexityWithVariablesQueries(): void
    {
        $query = 'query MyQuery($dog: String!) { human { dogs(name: $dog) { name } } }';

        $this->getRule()->setRawVariableValues(['dog' => 'Roots']);

        $this->assertDocumentValidators($query, 3, 4);
    }

    /** @throws \InvalidArgumentException */
    protected function getRule(int $max = 0): QueryComplexity
    {
        self::$rule ??= new QueryComplexity($max);
        self::$rule->setMaxQueryComplexity($max);

        return self::$rule;
    }

    public function testQueryWithEnabledIncludeDirectives(): void
    {
        $query = 'query MyQuery($withDogs: Boolean!) { human { dogs(name: "Root") @include(if:$withDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withDogs' => true]);

        $this->assertDocumentValidators($query, 3, 4);
    }

    public function testCoercesVariablesOfEachOperationSeparately(): void
    {
        $query = 'query A($withDogs: Boolean! = true) { human { dogs(name: "Root") @include(if: $withDogs) { name } } }'
            . ' query B($withDogs: Boolean! = false) { human { firstName @include(if: $withDogs) } }';

        $this->getRule()->setRawVariableValues([]);

        $this->assertDocumentValidators($query, 3, 4);
    }

    public function testCoercesVariablesOfEachOperationSeparatelyForComplexityArguments(): void
    {
        $query = 'query A($dogName: String) { human { dogs(name: $dogName) { name } } }'
            . ' query B($dogName: String = "Root") { human { dogs(name: $dogName) { name } } }';

        $this->getRule()->setRawVariableValues([]);

        $this->assertDocumentValidators($query, 12, 13);
    }

    public function testCoercesVariablesOfEachOperationSeparatelyInSharedFragments(): void
    {
        $query = 'query B($withDogs: Boolean! = false) { ...F }'
            . ' query A($withDogs: Boolean! = true) { ...F }'
            . ' fragment F on QueryRoot { human { dogs(name: "Root") @include(if: $withDogs) { name } } }';

        $this->getRule()->setRawVariableValues([]);

        $this->assertDocumentValidators($query, 3, 4);
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-7xh5-44rv-4vr4 */
    public function testExecuteQueryCoercesVariablesOnlyForTheExecutedOperation(): void
    {
        $coercions = 0;
        $countedInt = new CustomScalarType([
            'name' => 'CountedInt',
            'parseValue' => static function ($value) use (&$coercions) {
                ++$coercions;

                return $value;
            },
            'parseLiteral' => [Type::int(), 'parseLiteral'],
        ]);
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'plain' => [
                        'type' => Type::string(),
                        'args' => ['ids' => Type::listOf($countedInt)],
                    ],
                ],
            ]),
        ]);
        $operations = implode(' ', array_map(static fn (int $i): string => "query q{$i}(\$v: [CountedInt]) { plain(ids: \$v) @include(if: true) }", range(0, 99)));

        $result = GraphQL::executeQuery(
            $schema,
            $operations,
            null,
            null,
            ['v' => array_fill(0, 100, 1)],
            'q0',
            null,
            [new QueryComplexity(1000000)],
        );

        self::assertSame(['data' => ['plain' => null]], $result->toArray());
        $complexityAndExecutionCoercions = 200;
        self::assertSame($complexityAndExecutionCoercions, $coercions);
    }

    public function testQueryWithDisabledIncludeDirectives(): void
    {
        $query = 'query MyQuery($withDogs: Boolean!) { human { dogs(name: "Root") @include(if:$withDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withDogs' => false]);

        $this->assertDocumentValidators($query, 1, 2);
    }

    public function testQueryWithEnabledSkipDirectives(): void
    {
        $query = 'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @skip(if:$withoutDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withoutDogs' => true]);

        $this->assertDocumentValidators($query, 1, 2);
    }

    public function testQueryWithDisabledSkipDirectives(): void
    {
        $query = 'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @skip(if:$withoutDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withoutDogs' => false]);

        $this->assertDocumentValidators($query, 3, 4);
    }

    public function testQueryWithMultipleDirectives(): void
    {
        $query = 'query MyQuery($withDogs: Boolean!, $withoutDogName: Boolean!) { human { dogs(name: "Root") @include(if:$withDogs) { name @skip(if:$withoutDogName) } } }';

        $this->getRule()->setRawVariableValues([
            'withDogs' => true,
            'withoutDogName' => true,
        ]);

        $this->assertDocumentValidators($query, 2, 3);
    }

    public function testQueryWithCustomDirective(): void
    {
        $query = 'query MyQuery { human { ... on Human { firstName @foo(bar: false) } } }';

        $this->assertDocumentValidators($query, 2, 3);
    }

    public function testQueryWithCustomAndSkipDirective(): void
    {
        $query = 'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @skip(if:$withoutDogs) { name @foo(bar: true) } } }';

        $this->getRule()->setRawVariableValues(['withoutDogs' => true]);

        $this->assertDocumentValidators($query, 1, 2);
    }

    /** Verifies that a non-excluding directive appearing before @skip on the same field does not prevent the @skip from being evaluated, avoiding incorrect complexity. */
    public function testQueryWithNonExcludingDirectiveBeforeSkip(): void
    {
        // @foo appears before @skip on the same field; @skip(if:true) should still exclude dogs
        $query = 'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @foo(bar: true) @skip(if:$withoutDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withoutDogs' => true]);

        // dogs is excluded by @skip, so complexity is 1 (only human)
        $this->assertDocumentValidators($query, 1, 2);
    }

    /**
     * Verifies that @include(if:true) followed by @skip(if:true) on the same field correctly excludes it.
     * Without evaluating all directives, returning early on @include(if:true) would yield the wrong result.
     */
    public function testQueryWithIncludeAndSkipDirectives(): void
    {
        // @include(if:true) alone would include the field, but @skip(if:true) should still exclude it
        $query = 'query MyQuery($withDogs: Boolean!, $withoutDogs: Boolean!) { human { dogs(name: "Root") @include(if:$withDogs) @skip(if:$withoutDogs) { name } } }';

        $this->getRule()->setRawVariableValues(['withDogs' => true, 'withoutDogs' => true]);

        // dogs is excluded by @skip(if:true), so complexity is 1 (only human)
        $this->assertDocumentValidators($query, 1, 2);
    }

    public function testComplexityIntrospectionQuery(): void
    {
        $query = Introspection::getIntrospectionQuery();

        $this->assertDocumentValidator($query, 0);
    }

    public function testMixedIntrospectionAndRegularFields(): void
    {
        $query = 'query MyQuery { __schema { queryType { name } } human { firstName } }';

        $this->assertDocumentValidators($query, 2, 3);
    }

    public function testIntrospectionTypeMetaFieldQuery(): void
    {
        $this->assertIntrospectionTypeMetaFieldQuery(2);
    }

    public function testTypeNameMetaFieldQuery(): void
    {
        $this->assertTypeNameMetaFieldQuery(3);
    }

    public function testSkippedWhenThereAreOtherValidationErrors(): void
    {
        $query = 'query MyQuery { human(name: INVALID_VALUE) { dogs {name} } }';

        $reportedError = new Error('OtherValidatorError');
        $otherRule = new CustomValidationRule(
            'otherRule',
            static fn (ValidationContext $context): array => [
                NodeKind::OPERATION_DEFINITION => [
                    'leave' => static function () use ($context, $reportedError): void {
                        $context->reportError($reportedError);
                    },
                ],
            ]
        );

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse($query),
            [$otherRule, $this->getRule(1)]
        );

        self::assertCount(1, $errors);
        self::assertSame($reportedError, $errors[0]);
    }

    public function testMultipleOperations(): void
    {
        $query = <<<GRAPHQL
        query A { # complexity 2
          human { firstName }
        }
        query B { # complexity 12
          human { dogs { name } }
        }
        query C { # complexity 13
          human { firstName dogs { name } }
        }
        GRAPHQL;

        $schema = QuerySecuritySchema::buildSchema();
        $ast = Parser::parse($query);

        // When no operation exceeds the limit, `getQueryComplexity` returns complexity of the last operation.
        DocumentValidator::validate($schema, $ast, [$this->getRule(100)]);
        self::assertSame(13, self::$rule->getQueryComplexity());

        // When any operation exceeds the limit, `getQueryComplexity` returns the complexity of the first operation exceeding the limit.
        DocumentValidator::validate($schema, $ast, [$this->getRule(2)]);
        self::assertSame(12, self::$rule->getQueryComplexity());
    }

    protected static function getErrorMessage(int $max, int $count): string
    {
        return QueryComplexity::maxQueryComplexityErrorMessage($max, $count);
    }

    /**
     * Verifies that variable coercion is not triggered for fields without @include/@skip directives.
     * Previously, directiveExcludesField() called getVariableValues() for every field unconditionally.
     * Now it is lazy: coercion only happens when an \@include or \@skip directive is actually encountered on the field.
     *
     * This test passes a PHP integer for a variable declared as `String!`.
     * The `StringType` rejects non-string values in `parseValue`, so coercing this variable would throw.
     * With the old code (unconditional coercion) this would propagate as an exception through `directiveExcludesField` for every field.
     * With lazy coercion it is never triggered, because no field in the query uses @include or @skip.
     */
    public function testVariableCoercionIsLazyWhenNoIncludeOrSkipDirectives(): void
    {
        // $dog is declared but none of the fields use @include/@skip, so variable coercion should never be triggered by directiveExcludesField.
        $query = 'query MyQuery($dog: String!) { human { firstName } }';

        // An integer is rejected by StringType::parseValue, so if coercion ran (as it did before the lazy-coercion fix) it would throw.
        // With the fix, coercion is never triggered here because no field uses @include or @skip.
        $this->getRule()->setRawVariableValues(['dog' => 42]);

        // Should produce no errors from the complexity rule itself (complexity is within bounds)
        $this->assertDocumentValidators($query, 2, 3);
    }

    /** Verifies that variable coercion is cached: when multiple fields each have @skip, coercion is only performed once, not once per field. */
    public function testVariableCoercionIsCachedAcrossMultipleDirectives(): void
    {
        // Two fields each with @skip using the same variable.
        // Coercion should occur once and be cached.
        $query = 'query MyQuery($skipIt: Boolean!) { human { firstName @skip(if:$skipIt) dogs { name @skip(if:$skipIt) } } }';

        $this->getRule()->setRawVariableValues(['skipIt' => false]);

        // skipIt=false means nothing is skipped: complexity = human(1) + firstName(1) + dogs(10) + name(1) = 13
        $this->assertDocumentValidators($query, 13, 14);
    }

    /**
     * Variable coercion errors must be reported through the validation context rather than thrown.
     * This lets `DocumentValidator::validate()` return them like any other validation error.
     *
     * @see https://github.com/webonyx/graphql-php/issues/1967
     *
     * @dataProvider variableCoercionFailureProvider
     *
     * @param array<string, mixed> $rawVariableValues
     */
    public function testReportsVariableCoercionErrorsInsteadOfThrowing(
        string $query,
        array $rawVariableValues,
        string $expectedMessage
    ): void {
        $rule = $this->getRule(1);
        $rule->setRawVariableValues($rawVariableValues);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse($query),
            [$rule]
        );

        self::assertCount(1, $errors);
        self::assertSame($expectedMessage, $errors[0]->getMessage());

        // The complexity limit of 1 is not reported: without usable variable values the computed complexity is meaningless.
        self::assertStringNotContainsString('Max query complexity', $errors[0]->getMessage());
        self::assertSame(0, $rule->getQueryComplexity());
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function variableCoercionFailureProvider(): iterable
    {
        yield 'missing required variable on a field whose children exceed the limit' => [
            'query MyQuery($dogName: String!) { human { dogs(name: $dogName) { name master { firstName } } } }',
            [],
            'Variable "$dogName" of required type "String!" was not provided.',
        ];

        yield 'missing required variable used by @include' => [
            'query MyQuery($withDogs: Boolean!) { human { dogs(name: "Root") @include(if: $withDogs) { name } } }',
            [],
            'Variable "$withDogs" of required type "Boolean!" was not provided.',
        ];

        yield 'missing required variable used by @skip' => [
            'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @skip(if: $withoutDogs) { name } } }',
            [],
            'Variable "$withoutDogs" of required type "Boolean!" was not provided.',
        ];

        yield 'missing required variable used as a field argument' => [
            'query MyQuery($dog: String!) { human { dogs(name: $dog) { name } } }',
            [],
            'Variable "$dog" of required type "String!" was not provided.',
        ];

        yield 'invalid variable value used as a field argument' => [
            'query MyQuery($dog: String!) { human { dogs(name: $dog) { name } } }',
            ['dog' => 42],
            'Variable "$dog" got invalid value 42; String cannot represent a non string value: 42',
        ];
    }

    /** Every failing variable is reported, not just the first. */
    public function testReportsAllVariableCoercionErrors(): void
    {
        $rule = $this->getRule(1);
        $rule->setRawVariableValues([]);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('query MyQuery($withDogs: Boolean!, $dog: String!) { human { dogs(name: $dog) @include(if: $withDogs) { name } } }'),
            [$rule]
        );

        self::assertSame(
            [
                'Variable "$withDogs" of required type "Boolean!" was not provided.',
                'Variable "$dog" of required type "String!" was not provided.',
            ],
            array_map(static fn (Error $error): string => $error->getMessage(), $errors)
        );
    }

    /** Variable coercion errors carry the location of the offending variable definition, which the previously thrown error lost by concatenating messages. */
    public function testVariableCoercionErrorsHaveLocations(): void
    {
        $rule = $this->getRule(1);
        $rule->setRawVariableValues([]);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('query MyQuery($withDogs: Boolean!) { human { dogs(name: "Root") @include(if: $withDogs) { name } } }'),
            [$rule]
        );

        self::assertCount(1, $errors);
        self::assertEquals([new SourceLocation(1, 15)], $errors[0]->getLocations());
    }

    /** Coercion is only attempted once per document, even though the rule short-circuits the rest of the traversal after it fails. */
    public function testVariableCoercionFailureIsReportedOncePerDocument(): void
    {
        $query = <<<'GRAPHQL'
        query MyQuery($withoutDogs: Boolean!) {
          human {
            firstName @skip(if: $withoutDogs)
            dogs(name: "Root") @skip(if: $withoutDogs) { name }
          }
        }
        GRAPHQL;

        $rule = $this->getRule(1);
        $rule->setRawVariableValues([]);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse($query),
            [$rule]
        );

        self::assertCount(1, $errors);
    }

    /**
     * A coercion failure leaves `fieldComplexity()` holding a partial sum of whatever was visited before it failed.
     * Here `human` is counted but `dogs` short-circuits to 0.
     * That number must not reach `getQueryComplexity()`.
     */
    public function testDoesNotExposePartialComplexityAfterVariableCoercionFailure(): void
    {
        $rule = $this->getRule(100);
        $rule->setRawVariableValues([]);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('query MyQuery($dog: String!) { human { dogs(name: $dog) { name } } }'),
            [$rule]
        );

        self::assertCount(1, $errors);
        self::assertSame(0, $rule->getQueryComplexity());
    }

    /** A failed document must not leak its failure into the next one. */
    public function testVariableCoercionFailureIsResetBetweenDocuments(): void
    {
        $query = 'query MyQuery($withoutDogs: Boolean!) { human { dogs(name: "Root") @skip(if: $withoutDogs) { name } } }';
        $schema = QuerySecuritySchema::buildSchema();
        $ast = Parser::parse($query);

        $rule = $this->getRule(100);
        $rule->setRawVariableValues([]);
        self::assertCount(1, DocumentValidator::validate($schema, $ast, [$rule]));

        $rule->setRawVariableValues(['withoutDogs' => false]);
        self::assertSame([], DocumentValidator::validate($schema, $ast, [$rule]));
        self::assertSame(3, $rule->getQueryComplexity());
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff */
    public function testAbortsRepeatedFragmentWork(): void
    {
        $operations = implode(' ', array_map(static fn (int $i): string => "query Q{$i} { ...F }", range(1, 600)));
        $fields = str_repeat('human { firstName } ', 100);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse("{$operations} fragment F on QueryRoot { {$fields} }"),
            [$this->getRule(1000000)]
        );

        self::assertSame(['Fragment work limit reached. Validation aborted.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff */
    public function testAbortsRepeatedFragmentDirectiveWork(): void
    {
        $operations = implode(' ', array_map(static fn (int $i): string => "query Q{$i} { ...F }", range(1, 600)));
        $directives = str_repeat('@include(if: true) ', 100);

        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse("{$operations} fragment F on QueryRoot { human {$directives} { firstName } }"),
            [$this->getRule(1000000)]
        );

        self::assertSame(['Fragment work limit reached. Validation aborted.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }

    public function testSpendsNoFragmentWorkOutsideFragments(): void
    {
        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('{ a: human { firstName } b: human { firstName } }'),
            [$this->getRule(1000000)],
            null,
            ['maxFragmentWork' => 0]
        );

        self::assertSame([], $errors);
    }

    public function testSpendsNoFragmentWorkOnSelectionsAfterFragment(): void
    {
        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('{ ...F b: human { firstName } } fragment F on QueryRoot { human { firstName } }'),
            [$this->getRule(1000000)],
            null,
            ['maxFragmentWork' => 2]
        );

        self::assertSame([], $errors);
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-h682-28vx-h9ff */
    public function testSpendsFragmentWorkPerArgumentValueNode(): void
    {
        $errors = DocumentValidator::validate(
            QuerySecuritySchema::buildSchema(),
            Parser::parse('{ ...F } fragment F on QueryRoot { human(name: ["a", "b", "c"]) { firstName } }'),
            [$this->getRule(1000000)],
            null,
            ['maxFragmentWork' => 5]
        );

        self::assertSame(['Fragment work limit reached. Validation aborted.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
    }
}
