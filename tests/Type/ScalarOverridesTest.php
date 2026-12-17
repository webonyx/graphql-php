<?php declare(strict_types=1);

namespace GraphQL\Tests\Type;

use GraphQL\Error\InvariantViolation;
use GraphQL\GraphQL;
use GraphQL\Language\AST\BooleanValueNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use PHPUnit\Framework\TestCase;

/**
 * @see https://github.com/webonyx/graphql-php/issues/1424
 * @see StandardTypesTest for global static override tests
 */
final class ScalarOverridesTest extends TestCase
{
    /** @var array<string, ScalarType> */
    private static array $originalStandardTypes;

    public static function setUpBeforeClass(): void
    {
        self::$originalStandardTypes = Type::builtInScalars();
    }

    public function tearDown(): void
    {
        parent::tearDown();
        Type::overrideStandardTypes(self::$originalStandardTypes);
    }

    public function testTypesOverrideWorksEndToEnd(): void
    {
        $uppercaseString = self::createUppercaseString();

        $schema = new Schema([
            'query' => self::createQueryType(),
            'types' => [$uppercaseString],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
    }

    public function testTypesOverrideWorksInProductionMode(): void
    {
        $assertActive = (int) ini_get('assert.active');
        @ini_set('assert.active', '0');

        try {
            $uppercaseString = self::createUppercaseString();

            $schema = new Schema([
                'query' => self::createQueryType(),
                'types' => [$uppercaseString],
            ]);

            $result = GraphQL::executeQuery($schema, '{ greeting }');

            self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
        } finally {
            @ini_set('assert.active', (string) $assertActive);
        }
    }

    public function testTypesConfigOverrideWorksEndToEnd(): void
    {
        $uppercaseString = self::createUppercaseString();

        $schema = new Schema([
            'query' => self::createQueryType(),
            'types' => [$uppercaseString],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
    }

    public function testTypesConfigOverrideWorksWithAssumeValid(): void
    {
        $uppercaseString = self::createUppercaseString();

        $config = SchemaConfig::create([
            'query' => self::createQueryType(),
            'types' => [$uppercaseString],
        ]);
        $config->setAssumeValid(true);

        $schema = new Schema($config);

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
    }

    public function testIntrospectionUsesOverriddenScalar(): void
    {
        $uppercaseString = self::createUppercaseString();

        $schema = new Schema([
            'query' => self::createQueryType(),
            'types' => [$uppercaseString],
        ]);

        $result = GraphQL::executeQuery($schema, '{ __type(name: "Query") { fields { name } } }');

        $data = $result->toArray()['data'] ?? [];
        $fields = $data['__type']['fields'];
        $fieldNames = array_column($fields, 'name');

        self::assertContains('GREETING', $fieldNames);
    }

    public function testTwoSchemasWithDifferentOverridesAreIndependent(): void
    {
        $uppercaseString = new CustomScalarType([
            'name' => Type::STRING,
            'serialize' => static fn ($value): string => strtoupper((string) $value),
        ]);
        $reversedString = new CustomScalarType([
            'name' => Type::STRING,
            'serialize' => static fn ($value): string => strrev((string) $value),
        ]);

        $schemaA = new Schema([
            'query' => self::createQueryType(),
            'types' => [$uppercaseString],
        ]);

        $schemaB = new Schema([
            'query' => self::createQueryType(),
            'types' => [$reversedString],
        ]);

        $resultA = GraphQL::executeQuery($schemaA, '{ greeting }');
        $resultB = GraphQL::executeQuery($schemaB, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $resultA->toArray());
        self::assertSame(['data' => ['greeting' => 'dlrow olleh']], $resultB->toArray());
    }

    public function testNonOverriddenScalarsAreUnaffected(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
                'count' => [
                    'type' => Type::int(),
                    'resolve' => static fn (): int => 42,
                ],
                'ratio' => [
                    'type' => Type::float(),
                    'resolve' => static fn (): float => 3.14,
                ],
                'active' => [
                    'type' => Type::boolean(),
                    'resolve' => static fn (): bool => true,
                ],
                'identifier' => [
                    'type' => Type::id(),
                    'resolve' => static fn (): string => 'abc-123',
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$uppercaseString],
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting count ratio active identifier }');
        $data = $result->toArray()['data'] ?? [];

        self::assertSame('HELLO WORLD', $data['greeting']);
        self::assertSame(42, $data['count']);
        self::assertSame(3.14, $data['ratio']);
        self::assertTrue($data['active']);
        self::assertSame('abc-123', $data['identifier']);
    }

    public function testTypesOverrideSerializesEveryListItem(): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'greetings' => [
                        'type' => Type::listOf(Type::string()),
                        'resolve' => static fn (): array => ['hello', 'world'],
                    ],
                ],
            ]),
            'types' => [self::createUppercaseString()],
        ]);

        $result = GraphQL::executeQuery($schema, '{ greetings }');

        self::assertSame(['data' => ['greetings' => ['HELLO', 'WORLD']]], $result->toArray());
    }

    public function testTypesOverrideWithVariableOfOverriddenBuiltInScalarType(): void
    {
        $customID = self::createCustomID(static fn ($value): string => (string) $value);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'node' => [
                    'type' => Type::string(),
                    'args' => [
                        'id' => Type::nonNull(Type::id()),
                    ],
                    'resolve' => static fn ($root, array $args): string => 'node-' . $args['id'],
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$customID],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, 'query ($id: ID!) { node(id: $id) }', null, null, ['id' => 'abc-123']);

        self::assertEmpty($result->errors, isset($result->errors[0]) ? $result->errors[0]->getMessage() : '');
        self::assertSame(['data' => ['node' => 'node-abc-123']], $result->toArray());
    }

    public function testTypesOverrideWithNullableVariableOfOverriddenBuiltInScalarType(): void
    {
        $customString = self::createUppercaseString();

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'echo' => [
                    'type' => Type::string(),
                    'args' => [
                        'text' => Type::string(),
                    ],
                    'resolve' => static fn ($root, array $args): ?string => $args['text'] ?? null,
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$customString],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, 'query ($text: String) { echo(text: $text) }', null, null, ['text' => 'hello']);

        self::assertEmpty($result->errors, isset($result->errors[0]) ? $result->errors[0]->getMessage() : '');
        self::assertSame(['data' => ['echo' => 'HELLO']], $result->toArray());
    }

    public function testTypesOverrideWithInputObjectFieldOfOverriddenBuiltInScalarType(): void
    {
        $customID = self::createCustomID(static fn ($value): string => 'custom-' . $value);

        $inputType = new InputObjectType([
            'name' => 'NodeInput',
            'fields' => [
                'id' => Type::nonNull(Type::id()),
                'label' => Type::string(),
            ],
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'node' => [
                    'type' => Type::string(),
                    'args' => [
                        'input' => Type::nonNull($inputType),
                    ],
                    'resolve' => static fn ($root, array $args): string => $args['input']['id'] . ':' . ($args['input']['label'] ?? ''),
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$customID],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery(
            $schema,
            'query ($input: NodeInput!) { node(input: $input) }',
            null,
            null,
            ['input' => ['id' => 'abc-123', 'label' => 'test']],
        );

        self::assertEmpty($result->errors, isset($result->errors[0]) ? $result->errors[0]->getMessage() : '');
        self::assertSame(['data' => ['node' => 'custom-abc-123:test']], $result->toArray());
    }

    public function testTypesOverrideCallsParseLiteralForInlineArgument(): void
    {
        $parseLiteralCalled = false;

        $customID = new CustomScalarType([
            'name' => Type::ID,
            'serialize' => static fn ($value): string => (string) $value,
            'parseValue' => static fn ($value): string => 'parsed-' . $value,
            'parseLiteral' => static function ($node) use (&$parseLiteralCalled): string {
                $parseLiteralCalled = true;

                assert($node instanceof IntValueNode || $node instanceof StringValueNode);

                return 'literal-' . $node->value;
            },
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'node' => [
                    'type' => Type::string(),
                    'args' => [
                        'id' => Type::nonNull(Type::id()),
                    ],
                    'resolve' => static fn ($root, array $args): string => 'node-' . $args['id'],
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$customID],
        ]);

        $result = GraphQL::executeQuery($schema, '{ node(id: 123) }');

        self::assertEmpty($result->errors, isset($result->errors[0]) ? $result->errors[0]->getMessage() : '');
        self::assertTrue($parseLiteralCalled, 'Expected custom parseLiteral to be called for inline literal argument');
        self::assertSame(['data' => ['node' => 'node-literal-123']], $result->toArray());
    }

    public function testTypesOverrideCallsParseLiteralForDirectiveArgument(): void
    {
        $parseLiteralCalled = false;

        $customBoolean = new CustomScalarType([
            'name' => Type::BOOLEAN,
            'serialize' => static fn ($value): bool => (bool) $value,
            'parseValue' => static fn ($value): bool => (bool) $value,
            'parseLiteral' => static function ($node) use (&$parseLiteralCalled): bool {
                $parseLiteralCalled = true;

                self::assertInstanceOf(BooleanValueNode::class, $node);

                return $node->value;
            },
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello',
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $queryType,
            'types' => [$customBoolean],
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting @include(if: true) }');

        self::assertEmpty($result->errors, isset($result->errors[0]) ? $result->errors[0]->getMessage() : '');
        self::assertTrue($parseLiteralCalled, 'Expected custom parseLiteral to be called for directive argument');
        self::assertSame(['data' => ['greeting' => 'hello']], $result->toArray());
    }

    public function testTypesOverrideWorksWithTypeLoader(): void
    {
        $uppercaseString = self::createUppercaseString();

        $userType = new ObjectType([
            'name' => 'User',
            'fields' => [
                'name' => Type::string(),
            ],
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
                'user' => [
                    'type' => $userType,
                    'resolve' => static fn (): array => ['name' => 'Jane'],
                ],
            ],
        ]);

        $types = ['Query' => $queryType, 'User' => $userType];
        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $types[$name] ?? null,
            'types' => [$uppercaseString],
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting user { name } }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD', 'user' => ['name' => 'JANE']]], $result->toArray());
    }

    public function testTypesOverrideWorksWithTypeLoaderAndAssertValid(): void
    {
        $uppercaseString = self::createUppercaseString();

        $userType = new ObjectType([
            'name' => 'User',
            'fields' => [
                'name' => Type::string(),
            ],
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
                'user' => [
                    'type' => $userType,
                    'resolve' => static fn (): array => ['name' => 'Jane'],
                ],
            ],
        ]);

        $types = ['Query' => $queryType, 'User' => $userType];
        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $types[$name] ?? null,
            'types' => [$uppercaseString],
        ]);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, '{ greeting user { name } }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD', 'user' => ['name' => 'JANE']]], $result->toArray());
    }

    public function testGetTypeReturnsScalarOverrideWithTypeLoader(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = self::createQueryType();

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => [$uppercaseString],
        ]);

        self::assertSame($uppercaseString, $schema->getType(Type::STRING));
    }

    public function testTypesOverrideWorksWithCallableTypesConfig(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = self::createQueryType();

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => static fn (): array => [$uppercaseString],
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
    }

    public function testTypesOverrideWorksWithCallableGeneratorTypesConfig(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = self::createQueryType();

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => static function () use ($uppercaseString): \Generator {
                yield $uppercaseString;
            },
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());

        $schema->assertValid();
    }

    public function testTypesOverrideWorksWithGeneratorTypesConfig(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = self::createQueryType();

        /** @var \Generator<int, CustomScalarType> $types */
        $types = self::generateTypes($uppercaseString);

        $schema = new Schema([
            'query' => $queryType,
            'types' => $types,
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());

        $schema->assertValid();
    }

    public function testGetTypeThenAssertValidBothWorkWithTypeLoader(): void
    {
        $uppercaseString = self::createUppercaseString();

        $userType = new ObjectType([
            'name' => 'User',
            'fields' => [
                'name' => Type::string(),
            ],
        ]);

        $queryType = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
                'user' => [
                    'type' => $userType,
                    'resolve' => static fn (): array => ['name' => 'Jane'],
                ],
            ],
        ]);

        $types = ['Query' => $queryType, 'User' => $userType];
        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $types[$name] ?? null,
            'types' => [$uppercaseString],
        ]);

        self::assertSame($uppercaseString, $schema->getType(Type::STRING));

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, '{ greeting user { name } }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD', 'user' => ['name' => 'JANE']]], $result->toArray());
    }

    /** @see https://github.com/webonyx/graphql-php/issues/1874 */
    public function testExplicitScalarOverridesKeepLazyTypesUnresolved(): void
    {
        $queryType = self::createQueryType();
        $typesCalled = 0;

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => static function () use (&$typesCalled): array {
                ++$typesCalled;

                return [];
            },
            'scalarOverrides' => [],
        ]);

        self::assertSame(Type::boolean(), $schema->getType(Type::BOOLEAN));
        self::assertSame(Type::string(), $schema->getType(Type::STRING));

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'hello world']], $result->toArray());
        self::assertSame(0, $typesCalled, 'Expected built-in scalar lookups and query execution to not resolve the lazy types callable');
    }

    public function testExplicitScalarOverridesAreUsedWithoutResolvingLazyTypes(): void
    {
        $uppercaseString = self::createUppercaseString();
        $queryType = self::createQueryType();
        $typesCalled = 0;

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => static function () use (&$typesCalled): array {
                ++$typesCalled;

                return [];
            },
            'scalarOverrides' => [$uppercaseString],
        ]);

        self::assertSame($uppercaseString, $schema->getType(Type::STRING));

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
        self::assertSame(0, $typesCalled, 'Expected explicit scalar overrides to not resolve the lazy types callable');
    }

    public function testExplicitScalarOverridesWorkViaSchemaConfigSetter(): void
    {
        $uppercaseString = self::createUppercaseString();

        $config = SchemaConfig::create()
            ->setQuery(self::createQueryType())
            ->setScalarOverrides([$uppercaseString]);

        self::assertSame([Type::STRING => $uppercaseString], $config->getScalarOverrides());

        $schema = new Schema($config);

        $schema->assertValid();

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'HELLO WORLD']], $result->toArray());
    }

    public function testExplicitScalarOverridesApplyInTypeMap(): void
    {
        $uppercaseString = self::createUppercaseString();

        $schema = new Schema([
            'query' => self::createQueryType(),
            'scalarOverrides' => [$uppercaseString],
        ]);

        self::assertSame($uppercaseString, $schema->getTypeMap()[Type::STRING]);
    }

    public function testTypeMapStillResolvesLazyTypesWithExplicitScalarOverrides(): void
    {
        $extraType = new ObjectType([
            'name' => 'Extra',
            'fields' => [
                'id' => Type::id(),
            ],
        ]);
        $queryType = self::createQueryType();

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static fn (string $name): ?Type => $name === 'Query' ? $queryType : null,
            'types' => static fn (): array => [$extraType],
            'scalarOverrides' => [],
        ]);

        self::assertSame($extraType, $schema->getTypeMap()['Extra']);
    }

    public function testSetScalarOverridesNullResetsOverrides(): void
    {
        $uppercaseString = self::createUppercaseString();

        $config = SchemaConfig::create()
            ->setQuery(self::createQueryType())
            ->setScalarOverrides([$uppercaseString]);

        self::assertSame([Type::STRING => $uppercaseString], $config->getScalarOverrides());

        $config->setScalarOverrides(null);

        self::assertNull($config->getScalarOverrides());
    }

    public function testSetScalarOverridesAssertsScalarTypesAtDevelopmentTime(): void
    {
        $config = new SchemaConfig();

        $this->expectException(\AssertionError::class);
        // @phpstan-ignore-next-line intentionally wrong
        $config->setScalarOverrides([self::createQueryType()]);
    }

    public function testSchemaValidationRejectsNonBuiltInScalarNames(): void
    {
        $customScalar = new CustomScalarType([
            'name' => 'DateTime',
            'serialize' => static fn ($value): string => (string) $value,
        ]);

        $schema = new Schema([
            'query' => self::createQueryType(),
            'scalarOverrides' => [$customScalar],
        ]);

        $errors = $schema->validate();

        self::assertCount(1, $errors);
        self::assertStringContainsString('named after a built-in scalar', $errors[0]->getMessage());
    }

    public function testSchemaValidationRejectsNonScalarOverridesSetViaPublicProperty(): void
    {
        $config = SchemaConfig::create()->setQuery(self::createQueryType());
        // Bypass the setter's normalization to simulate direct misuse of the public property.
        // @phpstan-ignore-next-line intentionally wrong
        $config->scalarOverrides = [self::createQueryType()];

        $schema = new Schema($config);

        $errors = $schema->validate();

        self::assertCount(1, $errors);
        self::assertStringContainsString('instanceof', $errors[0]->getMessage());
    }

    /** @see https://github.com/webonyx/graphql-php/issues/1874 */
    public function testTypeLoaderIsNotCalledForBuiltInScalarNames(): void
    {
        $calledWith = [];
        $queryType = self::createQueryType();

        $schema = new Schema([
            'query' => $queryType,
            'typeLoader' => static function (string $name) use (&$calledWith, $queryType): ?Type {
                $calledWith[] = $name;

                if ($name === 'Query') {
                    return $queryType;
                }

                return null;
            },
        ]);

        $result = GraphQL::executeQuery($schema, '{ greeting }');

        self::assertSame(['data' => ['greeting' => 'hello world']], $result->toArray());

        foreach (Type::BUILT_IN_SCALAR_NAMES as $scalarName) {
            self::assertNotContains($scalarName, $calledWith, "typeLoader should not be called for built-in scalar '{$scalarName}'");
        }
    }

    /** @throws InvariantViolation */
    private static function createCustomID(\Closure $parseValue): CustomScalarType
    {
        return new CustomScalarType([
            'name' => Type::ID,
            'serialize' => static fn ($value): string => (string) $value,
            'parseValue' => $parseValue,
            'parseLiteral' => static function ($node): string {
                if (! $node instanceof StringValueNode) {
                    throw new \Exception('Expected a string literal for ID.');
                }

                return $node->value;
            },
        ]);
    }

    /** @throws InvariantViolation */
    private static function createUppercaseString(): CustomScalarType
    {
        return new CustomScalarType([
            'name' => Type::STRING,
            'serialize' => static fn ($value): string => strtoupper((string) $value),
            'parseValue' => static fn ($value): string => (string) $value,
            'parseLiteral' => static function ($node): string {
                if (! $node instanceof StringValueNode) {
                    throw new \Exception('Expected a string literal for String.');
                }

                return $node->value;
            },
        ]);
    }

    /** @return \Generator<int|string, ScalarType> */
    private static function generateTypes(ScalarType ...$types): \Generator
    {
        yield from $types;
    }

    /** @throws InvariantViolation */
    private static function createQueryType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
            ],
        ]);
    }
}
