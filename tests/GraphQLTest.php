<?php declare(strict_types=1);

namespace GraphQL\Tests;

use GraphQL\Executor\Executor;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryComplexity;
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
