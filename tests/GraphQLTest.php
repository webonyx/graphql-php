<?php declare(strict_types=1);

namespace GraphQL\Tests;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Executor;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\ValidationRule;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type ParserOptions from Parser
 * @phpstan-import-type ValidationOptions from DocumentValidator
 * @phpstan-import-type ExecutionOptions from Executor
 * @phpstan-import-type RequestOptions from GraphQL
 */
final class GraphQLTest extends TestCase
{
    public function testRequestOptionsMatchStageOptions(): void
    {
        self::assertSame('maxTokens', self::toRequestOptionKey('maxTokens'));
        self::assertSame('maxTokens', self::toStageOptionKey('maxTokens'));
        self::assertSame(['maxTokens' => 1], self::toRequestOptions(['maxTokens' => 1]));
    }

    /**
     * PHPStan fails here when a stage accepts a value RequestOptions rejects.
     *
     * @param ParserOptions|ValidationOptions|ExecutionOptions $stageOptions
     *
     * @return RequestOptions
     */
    private static function toRequestOptions(array $stageOptions): array
    {
        return $stageOptions;
    }

    /**
     * PHPStan fails here when RequestOptions lacks a key of a stage.
     *
     * @param key-of<ParserOptions>|key-of<ValidationOptions>|key-of<ExecutionOptions> $stageOptionKey
     *
     * @return key-of<RequestOptions>
     */
    private static function toRequestOptionKey(string $stageOptionKey): string
    {
        return $stageOptionKey;
    }

    /**
     * PHPStan fails here when no stage reads a key of RequestOptions.
     *
     * @param key-of<RequestOptions> $requestOptionKey
     *
     * @return key-of<ParserOptions>|key-of<ValidationOptions>|key-of<ExecutionOptions>
     */
    private static function toStageOptionKey(string $requestOptionKey): string
    {
        return $requestOptionKey;
    }

    public function testExecuteQueryPassesMaxCoercionErrors(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'test' => [
                        'type' => Type::string(),
                        'args' => ['arg' => Type::int()],
                    ],
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery(
            $schema,
            'query($a: Int!, $b: Int!) { a: test(arg: $a) b: test(arg: $b) }',
            null,
            null,
            null,
            null,
            null,
            null,
            ['maxCoercionErrors' => 1],
        );

        self::assertCount(2, $result->errors);
        self::assertSame('Too many errors processing variables, error limit reached. Execution aborted.', $result->errors[1]->getMessage());
    }

    public function testExecuteQueryPassesMaxLookAheadFieldsToResolveInfo(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => new ObjectType([
                            'name' => 'Root',
                            'fields' => ['a' => Type::string(), 'b' => Type::string()],
                        ]),
                        'resolve' => static fn ($_, array $__, $___, ResolveInfo $info): array => $info->getFieldSelection(),
                    ],
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ root { a b } }', null, null, null, null, null, null, ['maxLookAheadFields' => 1]);

        self::assertCount(1, $result->errors);
        self::assertSame('Look-ahead exceeded the maximum number of fields: 1.', $result->errors[0]->getMessage());
    }

    public function testExecuteQueryPassesParserOptions(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => ['a' => Type::string()],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ a }', null, null, null, null, null, null, ['maxTokens' => 2]);

        self::assertCount(1, $result->errors);
        self::assertSame('Syntax Error: Document contains more than 2 tokens. Parsing aborted.', $result->errors[0]->getMessage());
    }

    public function testExecuteQueryPassesValidationOptions(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => ['a' => Type::string()],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ b c }', null, null, null, null, null, null, ['maxErrors' => 1]);

        self::assertCount(2, $result->errors);
        self::assertSame('Too many validation errors, error limit reached. Validation aborted.', $result->errors[1]->getMessage());
    }

    public function testExecuteQueryPassesMaxCoercionErrorsToQueryComplexity(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'test' => [
                        'type' => Type::string(),
                        'args' => ['arg' => Type::int()],
                        'complexity' => static fn (int $childrenComplexity, array $args): int => 1,
                    ],
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery(
            $schema,
            'query($a: Int!, $b: Int!) { a: test(arg: $a) b: test(arg: $b) }',
            null,
            null,
            null,
            null,
            null,
            [new QueryComplexity(100)],
            ['maxCoercionErrors' => 1],
        );

        self::assertCount(2, $result->errors);
        self::assertSame('Too many errors processing variables, error limit reached. Execution aborted.', $result->errors[1]->getMessage());
    }

    public function testExecuteQueryPassesHideSuggestionsToValidation(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => ['name' => Type::string()],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ nam }', null, null, null, null, null, null, ['hideSuggestions' => true]);

        self::assertCount(1, $result->errors);
        self::assertSame('Cannot query field "nam" on type "Query".', $result->errors[0]->getMessage());
    }

    public function testExecuteQueryPassesHideSuggestionsToVariableCoercion(): void
    {
        $result = GraphQL::executeQuery(
            self::colorSchema(),
            'query($color: Color) { test(color: $color) }',
            null,
            null,
            ['color' => 'REDD'],
            null,
            null,
            null,
            ['hideSuggestions' => true],
        );

        self::assertCount(1, $result->errors);
        self::assertSame('Variable "$color" got invalid value "REDD"; Value "REDD" does not exist in "Color" enum.', $result->errors[0]->getMessage());
    }

    public function testExecuteQueryPassesHideSuggestionsToQueryComplexity(): void
    {
        $result = GraphQL::executeQuery(
            self::colorSchema(),
            'query($color: Color) { test(color: $color) }',
            null,
            null,
            ['color' => 'REDD'],
            null,
            null,
            [new QueryComplexity(100)],
            ['hideSuggestions' => true],
        );

        self::assertCount(1, $result->errors);
        self::assertSame('Variable "$color" got invalid value "REDD"; Value "REDD" does not exist in "Color" enum.', $result->errors[0]->getMessage());
    }

    /** @throws InvariantViolation */
    private static function colorSchema(): Schema
    {
        return new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'test' => [
                        'type' => Type::string(),
                        'args' => [
                            'color' => new EnumType([
                                'name' => 'Color',
                                'values' => ['RED'],
                            ]),
                        ],
                        'complexity' => static fn (int $childrenComplexity, array $args): int => 1,
                    ],
                ],
            ]),
        ]);
    }

    public function testExecuteQueryLimitsComplexityOfTheExecutedOperationWithRule(): void
    {
        $rule = new QueryComplexity(10);

        $result = GraphQL::executeQuery(
            self::complexitySchema(),
            'query Cheap { cheap } query Expensive { expensive }',
            null,
            null,
            null,
            'Cheap',
            null,
            [$rule],
        );

        self::assertSame(['data' => ['cheap' => null]], $result->toArray());
        self::assertSame(1, $rule->getQueryComplexity());
    }

    public function testExecuteQueryRejectsComplexityAboveRuleLimit(): void
    {
        $rule = new QueryComplexity(10);

        $result = GraphQL::executeQuery(
            self::complexitySchema(),
            'query Cheap { cheap } query Expensive { expensive }',
            null,
            null,
            null,
            'Expensive',
            null,
            [$rule],
        );

        self::assertSame(['Max query complexity should be 10 but got 100.'], array_map(static fn (Error $error): string => $error->getMessage(), $result->errors));
        self::assertSame(100, $rule->getQueryComplexity());
    }

    /**
     * @dataProvider maxQueryComplexityProvider
     *
     * @param array<ValidationRule>|null $validationRules
     * @param array<string, mixed> $expected
     */
    public function testExecuteQueryLimitsComplexityWithExecutionOption(?array $validationRules, string $operationName, array $expected): void
    {
        $result = GraphQL::executeQuery(
            self::complexitySchema(),
            'query Cheap { cheap } query Expensive { expensive }',
            null,
            null,
            null,
            $operationName,
            null,
            $validationRules,
            ['maxQueryComplexity' => 10],
        );

        self::assertSame($expected, $result->toArray());
    }

    /** @return iterable<string, array{array<ValidationRule>|null, string, array<string, mixed>}> */
    public static function maxQueryComplexityProvider(): iterable
    {
        yield 'below the limit' => [null, 'Cheap', ['data' => ['cheap' => null]]];
        yield 'above the limit' => [null, 'Expensive', ['errors' => [['message' => 'Max query complexity should be 10 but got 100.']]]];
        yield 'above the limit, skipping validation' => [[], 'Expensive', ['errors' => [['message' => 'Max query complexity should be 10 but got 100.']]]];
    }

    public function testExecuteQueryRejectsComplexityLimitInRuleAndOption(): void
    {
        $this->expectExceptionObject(new InvariantViolation('Limit query complexity either with the maxQueryComplexity execution option or with the QueryComplexity validation rule, not both.'));

        GraphQL::executeQuery(
            self::complexitySchema(),
            '{ cheap }',
            null,
            null,
            null,
            null,
            null,
            [new QueryComplexity(10)],
            ['maxQueryComplexity' => 10],
        );
    }

    public function testExecuteQueryEnforcesStrictestRuleLimit(): void
    {
        $result = GraphQL::executeQuery(
            self::complexitySchema(),
            '{ expensive }',
            null,
            null,
            null,
            null,
            null,
            [new QueryComplexity(10), new QueryComplexity(1000)],
        );

        self::assertSame(['Max query complexity should be 10 but got 100.'], array_map(static fn (Error $error): string => $error->getMessage(), $result->errors));
    }

    public function testExecuteQueryResetsRuleComplexityOnValidationError(): void
    {
        $rule = new QueryComplexity(1000);
        $rules = array_merge(GraphQL::getStandardValidationRules(), [$rule]);
        GraphQL::executeQuery(self::complexitySchema(), '{ expensive }', null, null, null, null, null, $rules);

        GraphQL::executeQuery(self::complexitySchema(), '{ unknown }', null, null, null, null, null, $rules);

        self::assertSame(0, $rule->getQueryComplexity());
    }

    public function testExecuteQueryRejectsComplexityLimitInRuleAndOptionBeforeValidation(): void
    {
        $this->expectException(InvariantViolation::class);

        GraphQL::executeQuery(
            self::complexitySchema(),
            '{ unknown }',
            null,
            null,
            null,
            null,
            null,
            array_merge(GraphQL::getStandardValidationRules(), [new QueryComplexity(10)]),
            ['maxQueryComplexity' => 10],
        );
    }

    public function testExecuteQueryRejectsComplexityLimitInRuleSubclassAndOption(): void
    {
        $this->expectException(InvariantViolation::class);

        GraphQL::executeQuery(
            self::complexitySchema(),
            '{ cheap }',
            null,
            null,
            null,
            null,
            null,
            [new class(10) extends QueryComplexity {}],
            ['maxQueryComplexity' => 10],
        );
    }

    public function testExecuteQueryLimitsComplexityWithGlobalRule(): void
    {
        $defaultRule = DocumentValidator::getRule(QueryComplexity::class);
        self::assertInstanceOf(QueryComplexity::class, $defaultRule, 'registered by default');
        $rule = new QueryComplexity(10);
        DocumentValidator::addRule($rule);
        try {
            $result = GraphQL::executeQuery(self::complexitySchema(), 'query Cheap { cheap } query Expensive { expensive }', null, null, null, 'Cheap');
        } finally {
            DocumentValidator::addRule($defaultRule);
        }

        self::assertSame(['data' => ['cheap' => null]], $result->toArray());
        self::assertSame(1, $rule->getQueryComplexity());
    }

    public function testExecuteQueryKeepsQueryComplexitySubclassInValidation(): void
    {
        $rule = new class(10) extends QueryComplexity {
            public static function maxQueryComplexityErrorMessage(int $max, int $count): string
            {
                return 'custom';
            }
        };

        $result = GraphQL::executeQuery(self::complexitySchema(), 'query ($arg: Int) { expensive @include(if: true) }', null, null, ['arg' => 1], null, null, [$rule]);

        self::assertSame(['custom'], array_map(static fn (Error $error): string => $error->getMessage(), $result->errors));
    }

    /** @throws InvariantViolation */
    private static function complexitySchema(): Schema
    {
        return new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'cheap' => Type::string(),
                    'expensive' => [
                        'type' => Type::string(),
                        'complexity' => static fn (): int => 100,
                    ],
                ],
            ]),
        ]);
    }

    public function testPromiseToExecute(): void
    {
        $promiseAdapter = new SyncPromiseAdapter();
        $schema = new Schema(
            (new SchemaConfig())
                ->setQuery(new ObjectType([
                    'name' => 'Query',
                    'fields' => [
                        'sayHi' => [
                            'type' => Type::nonNull(Type::string()),
                            'args' => [
                                'name' => [
                                    'type' => Type::nonNull(Type::string()),
                                ],
                            ],
                            'resolve' => static fn ($rootValue, array $args): Promise => $promiseAdapter->createFulfilled("Hi {$args['name']}!"),
                        ],
                    ],
                ]))
        );

        $promise = GraphQL::promiseToExecute($promiseAdapter, $schema, '{ sayHi(name: "John") }');
        $result = $promiseAdapter->wait($promise);
        self::assertSame(['data' => ['sayHi' => 'Hi John!']], $result->toArray());
    }
}
