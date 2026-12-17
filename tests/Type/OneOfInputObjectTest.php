<?php declare(strict_types=1);

namespace GraphQL\Tests\Type;

use GraphQL\Error\InvariantViolation;
use GraphQL\GraphQL;
use GraphQL\Tests\TestCaseBase;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\Value;

final class OneOfInputObjectTest extends TestCaseBase
{
    public function testOneOfInputObjectBasicDefinition(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        self::assertTrue($oneOfInput->isOneOf());
        self::assertCount(2, $oneOfInput->getFields());
    }

    public function testOneOfInputObjectValidation(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        // Should not throw for valid oneOf input
        $oneOfInput->assertValid();
        $this->assertDidNotCrash();
    }

    public function testOneOfInputObjectRejectsNonNullFields(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::nonNull(Type::string()), // This should fail
                'intField' => Type::int(),
            ],
        ]);

        $this->expectException(InvariantViolation::class);
        $this->expectExceptionMessage('OneOf input object type OneOfInput field stringField must be nullable');

        $oneOfInput->assertValid();
    }

    public function testOneOfInputObjectRejectsDefaultValues(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => [
                    'type' => Type::string(),
                    'defaultValue' => 'default', // This should fail
                ],
                'intField' => Type::int(),
            ],
        ]);

        $this->expectException(InvariantViolation::class);
        $this->expectExceptionMessage('OneOf input object type OneOfInput field stringField cannot have a default value');

        $oneOfInput->assertValid();
    }

    public function testOneOfInputObjectRequiresAtLeastOneField(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [], // Empty fields array should fail
        ]);

        $this->expectException(InvariantViolation::class);
        $this->expectExceptionMessage('OneOf input object type OneOfInput must define one or more fields');

        $oneOfInput->assertValid();
    }

    public function testOneOfInputObjectSchemaValidation(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'test' => [
                    'type' => Type::string(),
                    'args' => [
                        'input' => $oneOfInput,
                    ],
                    'resolve' => static fn () => 'test',
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $query,
        ]);

        // Valid query with exactly one field
        $validQuery = '{ test(input: { stringField: "hello" }) }';
        $result = GraphQL::executeQuery($schema, $validQuery);
        self::assertEmpty($result->errors);

        // Invalid query with multiple fields
        $invalidQuery = '{ test(input: { stringField: "hello", intField: 42 }) }';
        $result = GraphQL::executeQuery($schema, $invalidQuery);
        self::assertNotEmpty($result->errors);
        self::assertCount(1, $result->errors);
        self::assertStringContainsString('must specify exactly one field', $result->errors[0]->getMessage());

        // Invalid query with no fields
        $emptyQuery = '{ test(input: {}) }';
        $result = GraphQL::executeQuery($schema, $emptyQuery);
        self::assertNotEmpty($result->errors);
        self::assertCount(1, $result->errors);
        self::assertStringContainsString('must specify exactly one field', $result->errors[0]->getMessage());

        // Invalid query with null field value
        $nullQuery = '{ test(input: { stringField: null }) }';
        $result = GraphQL::executeQuery($schema, $nullQuery);
        self::assertNotEmpty($result->errors);
        self::assertCount(1, $result->errors);
        self::assertStringContainsString('must be non-null', $result->errors[0]->getMessage());
    }

    public function testOneOfIntrospection(): void
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        $regularInput = new InputObjectType([
            'name' => 'RegularInput',
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'test' => [
                    'type' => Type::string(),
                    'resolve' => static fn () => 'test',
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $query,
            'types' => [$oneOfInput, $regularInput],
        ]);

        $introspectionQuery = '
            {
                __schema {
                    types {
                        name
                        isOneOf
                    }
                }
            }
        ';

        $result = GraphQL::executeQuery($schema, $introspectionQuery);
        self::assertEmpty($result->errors);

        $types = $result->data['__schema']['types'] ?? [];
        $oneOfType = null;
        $regularType = null;

        foreach ($types as $type) {
            if ($type['name'] === 'OneOfInput') {
                $oneOfType = $type;
            } elseif ($type['name'] === 'RegularInput') {
                $regularType = $type;
            }
        }

        self::assertNotNull($oneOfType);
        self::assertNotNull($regularType);
        self::assertTrue($oneOfType['isOneOf']);
        self::assertFalse($regularType['isOneOf']); // Should be false for regular input objects
    }

    public function testOneOfCoercionValidation(): void
    {
        $oneOfType = new InputObjectType([
            'name' => 'OneOfInput',
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
            'isOneOf' => true,
        ]);

        // Test valid input (exactly one field)
        $validResult = Value::coerceInputValue(['stringField' => 'test'], $oneOfType, null, null, PHP_INT_MAX);
        self::assertNull($validResult['errors']);
        self::assertEquals(['stringField' => 'test'], $validResult['value']);

        // Test invalid input (no fields)
        $noFieldsResult = Value::coerceInputValue([], $oneOfType, null, null, PHP_INT_MAX);
        self::assertNotNull($noFieldsResult['errors']);
        self::assertCount(1, $noFieldsResult['errors']);
        self::assertEquals('OneOf input object "OneOfInput" must specify exactly one field.', $noFieldsResult['errors'][0]->getMessage());

        // Test invalid input (multiple fields)
        $multipleFieldsResult = Value::coerceInputValue(['stringField' => 'test', 'intField' => 42], $oneOfType, null, null, PHP_INT_MAX);
        self::assertNotNull($multipleFieldsResult['errors']);
        self::assertCount(1, $multipleFieldsResult['errors']);
        self::assertEquals('OneOf input object "OneOfInput" must specify exactly one field.', $multipleFieldsResult['errors'][0]->getMessage());

        // Test invalid input (null field value)
        $nullFieldResult = Value::coerceInputValue(['stringField' => null], $oneOfType, null, null, PHP_INT_MAX);
        self::assertNotNull($nullFieldResult['errors']);
        self::assertCount(1, $nullFieldResult['errors']);
        self::assertEquals('OneOf input object "OneOfInput" field "stringField" must be non-null.', $nullFieldResult['errors'][0]->getMessage());
    }

    /**
     * A @oneOf literal must have exactly one non-null field once variables are resolved.
     *
     * @dataProvider oneOfFieldFromVariableCases
     *
     * @param array<string, mixed> $variableValues
     * @param array<string, mixed> $expected
     */
    public function testOneOfFieldFromVariable(string $query, array $variableValues, array $expected): void
    {
        $result = GraphQL::executeQuery($this->buildOneOfArgumentSchema(), $query, null, null, $variableValues);

        self::assertSame($expected, $result->toArray());
    }

    /** @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}> */
    public static function oneOfFieldFromVariableCases(): iterable
    {
        $invalid = [
            'errors' => [
                [
                    'message' => 'Argument "input" has invalid value { a: $a }.',
                    'locations' => [['line' => 1, 'column' => 34]],
                    'path' => ['test'],
                ],
            ],
            'data' => ['test' => null],
        ];

        yield 'variable resolves to null' => [
            'query ($a: String) { test(input: { a: $a }) }',
            ['a' => null],
            $invalid,
        ];

        yield 'variable is missing' => [
            'query ($a: String) { test(input: { a: $a }) }',
            [],
            $invalid,
        ];

        yield 'variable resolves to a value' => [
            'query ($a: String) { test(input: { a: $a }) }',
            ['a' => 'hello'],
            ['data' => ['test' => 'test']],
        ];

        yield 'whole argument is null' => [
            'query ($input: OneOfInput) { test(input: $input) }',
            ['input' => null],
            ['data' => ['test' => 'test']],
        ];
    }

    /**
     * Builds a schema with a field that takes a @oneOf input object as its argument.
     *
     *   input OneOfInput @oneOf {
     *     a: String
     *     b: Int
     *   }
     *
     *   type Query {
     *     test(input: OneOfInput): String
     *   }
     *
     * @throws \GraphQL\Error\InvariantViolation
     */
    private function buildOneOfArgumentSchema(): Schema
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'a' => Type::string(),
                'b' => Type::int(),
            ],
        ]);

        return new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'test' => [
                        'type' => Type::string(),
                        'args' => ['input' => $oneOfInput],
                        'resolve' => static fn () => 'test',
                    ],
                ],
            ]),
        ]);
    }

    /** When a nullable @oneOf field is passed as null via variables, no @oneOf validation should trigger. */
    public function testNullableOneOfFieldPassedAsNullVariable(): void
    {
        $schema = $this->buildOneOfSchema();

        $result = GraphQL::executeQuery(
            $schema,
            '{ test(input: { oneOfField: null, name: "hello" }) }',
        );

        self::assertEmpty($result->errors, sprintf(
            'Expected no errors when passing null for a nullable @oneOf field, got: %s',
            implode(', ', array_map(static fn ($e) => $e->getMessage(), $result->errors)),
        ));
    }

    /** When a nullable @oneOf field is omitted entirely, no @oneOf validation should trigger. */
    public function testNullableOneOfFieldOmittedFromInput(): void
    {
        $schema = $this->buildOneOfSchema();

        $result = GraphQL::executeQuery(
            $schema,
            '{ test(input: { name: "hello" }) }',
        );

        self::assertEmpty($result->errors, sprintf(
            'Expected no errors when omitting a nullable @oneOf field, got: %s',
            implode(', ', array_map(static fn ($e) => $e->getMessage(), $result->errors)),
        ));
    }

    /** When both @oneOf fields are provided (one non-null, one null), the count check should take precedence over the null check, producing the more actionable "must specify exactly one field" error. */
    public function testOneOfCoercionWithMultipleFieldsReportsCountErrorOverNullError(): void
    {
        $oneOfType = new InputObjectType([
            'name' => 'OneOfInput',
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
            'isOneOf' => true,
        ]);

        $result = Value::coerceInputValue(['stringField' => 'test', 'intField' => null], $oneOfType, null, null, PHP_INT_MAX);
        self::assertNotNull($result['errors']);
        self::assertCount(1, $result['errors']);
        self::assertEquals('OneOf input object "OneOfInput" must specify exactly one field.', $result['errors'][0]->getMessage());
    }

    /**
     * Builds a schema with a regular input type that contains a nullable @oneOf field.
     *
     *   input TestInput {
     *     oneOfField: OneOfInput
     *     name: String!
     *   }
     *   input OneOfInput @oneOf {
     *     stringField: String
     *     intField: Int
     *   }
     *
     * @throws \GraphQL\Error\InvariantViolation
     */
    private function buildOneOfSchema(): Schema
    {
        $oneOfInput = new InputObjectType([
            'name' => 'OneOfInput',
            'isOneOf' => true,
            'fields' => [
                'stringField' => Type::string(),
                'intField' => Type::int(),
            ],
        ]);

        $testInput = new InputObjectType([
            'name' => 'TestInput',
            'fields' => [
                'oneOfField' => $oneOfInput,
                'name' => Type::nonNull(Type::string()),
            ],
        ]);

        return new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'test' => [
                        'type' => Type::string(),
                        'args' => ['input' => Type::nonNull($testInput)],
                        'resolve' => static fn () => 'test',
                    ],
                ],
            ]),
        ]);
    }
}
