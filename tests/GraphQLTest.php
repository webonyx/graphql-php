<?php declare(strict_types=1);

namespace GraphQL\Tests;

use GraphQL\Error\Error;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use PHPUnit\Framework\TestCase;

final class GraphQLTest extends TestCase
{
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

    public function testExecuteQueryLimitsValidationErrors(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'ok' => Type::string(),
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ a b c }', null, null, null, null, null, null, 1);

        self::assertSame(
            [
                'Cannot query field "a" on type "Query".',
                'Too many validation errors, error limit reached. Validation aborted.',
            ],
            array_map(static fn (Error $error): string => $error->getMessage(), $result->errors)
        );
    }
}
