<?php declare(strict_types=1);

namespace GraphQL\Tests\Executor;

use GraphQL\Error\Error;
use GraphQL\Executor\Complexity;
use GraphQL\Language\Parser;
use GraphQL\Tests\Validator\QuerySecuritySchema;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use PHPUnit\Framework\TestCase;

final class ComplexityTest extends TestCase
{
    /** @dataProvider executedOperationProvider */
    public function testCalculatesTheExecutedOperation(string $query, ?string $operationName, int $complexity): void
    {
        $result = Complexity::calculate(QuerySecuritySchema::buildSchema(), Parser::parse($query), null, $operationName);

        self::assertSame([[], $complexity], $result);
    }

    /** @return iterable<string, array{string, string|null, int}> */
    public static function executedOperationProvider(): iterable
    {
        $operations = 'query Small { human { firstName } } query Large { human { dogs { name } } }';

        yield 'named operation' => [$operations, 'Small', 2];
        yield 'no name with multiple operations' => [$operations, null, 0];
        yield 'unknown name' => [$operations, 'Unknown', 0];
        yield 'no name with one operation' => ['query { human { firstName } }', null, 2];
        yield 'last of duplicate names' => ['query Op { human { firstName } } query Op { human { dogs { name } } }', 'Op', 12];
    }

    public function testSkipsFieldsExcludedByVariables(): void
    {
        $document = Parser::parse('query ($withDogs: Boolean!) { human { firstName dogs @include(if: $withDogs) { name } } }');

        $result = Complexity::calculate(QuerySecuritySchema::buildSchema(), $document, ['withDogs' => false]);

        self::assertSame([[], 2], $result);
    }

    public function testReturnsVariableCoercionErrors(): void
    {
        $document = Parser::parse('query ($withDogs: Boolean!) { human { dogs @include(if: $withDogs) { name } } }');

        [$errors, $complexity] = Complexity::calculate(QuerySecuritySchema::buildSchema(), $document);

        self::assertSame(['Variable "$withDogs" of required type "Boolean!" was not provided.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
        self::assertSame(0, $complexity);
    }

    public function testInputObjectCoercionUsesTheVariableEncoding(): void
    {
        $schema = BuildSchema::build('input Filter { tag: String } type Query { search(filter: Filter): Int }');
        $document = Parser::parse('query ($f: Filter) { search(filter: $f) @include(if: true) }');
        $variables = ['f' => []];

        self::assertSame([[], 1], Complexity::calculate($schema, $document, $variables));
        [$errors] = Complexity::calculate($schema, $document, $variables, null, ['requireObjectInputs' => true]);
        self::assertSame('Variable "$f" got invalid value []; Expected type "Filter" to be an object.', $errors[0]->getMessage());
    }

    public function testReturnsMoreCoercionErrorsThanTheValidationErrorLimit(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'plain' => [
                        'type' => Type::string(),
                        'args' => ['ids' => Type::listOf(Type::int())],
                    ],
                ],
            ]),
        ]);
        $document = Parser::parse('query ($v: [Int]) { plain(ids: $v) @include(if: true) }');

        [$errors] = Complexity::calculate($schema, $document, ['v' => array_fill(0, 200, 'x')], null, ['maxQueryComplexity' => 10, 'maxCoercionErrors' => 150]);

        self::assertCount(151, $errors);
        self::assertSame('Too many errors processing variables, error limit reached. Execution aborted.', $errors[150]->getMessage());
    }

    public function testReturnsErrorAboveTheLimit(): void
    {
        $document = Parser::parse('{ human { dogs { name } } }');

        [$errors, $complexity] = Complexity::calculate(QuerySecuritySchema::buildSchema(), $document, null, null, ['maxQueryComplexity' => 11]);

        self::assertSame(['Max query complexity should be 11 but got 12.'], array_map(static fn (Error $error): string => $error->getMessage(), $errors));
        self::assertSame(12, $complexity);
    }
}
