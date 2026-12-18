<?php declare(strict_types=1);

namespace GraphQL\Tests\Type;

use GraphQL\Error\DebugFlag;
use GraphQL\Error\SerializationError;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Tests\TestCaseBase;
use GraphQL\Tests\Type\PhpEnumType\DocBlockPhpEnum;
use GraphQL\Tests\Type\PhpEnumType\IntPhpEnum;
use GraphQL\Tests\Type\PhpEnumType\MultipleDeprecationsPhpEnum;
use GraphQL\Tests\Type\PhpEnumType\MultipleDescriptionsCasePhpEnum;
use GraphQL\Tests\Type\PhpEnumType\MultipleDescriptionsPhpEnum;
use GraphQL\Tests\Type\PhpEnumType\PhpEnum;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\PhpEnumType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\SchemaExtender;
use GraphQL\Utils\SchemaPrinter;

final class PhpEnumTypeTest extends TestCaseBase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (version_compare(phpversion(), '8.1', '<')) {
            self::markTestSkipped('Native PHP enums are only available with PHP 8.1');
        }
    }

    public function testConstructEnumTypeFromPhpEnum(): void
    {
        $enumType = new PhpEnumType(PhpEnum::class);
        self::assertSame(<<<'GRAPHQL'
"foo"
enum PhpEnum {
  "bar"
  A
  B @deprecated
  C @deprecated(reason: "baz")
}
GRAPHQL, SchemaPrinter::printType($enumType));
    }

    public function testConstructEnumTypeFromPhpEnumWithOverwrittenDefaults(): void
    {
        $astNode = Parser::enumTypeDefinition(<<<'GRAPHQL'
enum MyEnum @directiveA
GRAPHQL);
        $extensionASTNode1 = Parser::enumTypeExtension(<<<'GRAPHQL'
extend enum MyEnum @directiveB
GRAPHQL);
        $extensionASTNode2 = Parser::enumTypeExtension(<<<'GRAPHQL'
extend enum MyEnum @directiveC
GRAPHQL);
        $enumType = new PhpEnumType(
            PhpEnum::class,
            'MyEnum',
            'My description.',
            $astNode,
            [$extensionASTNode1, $extensionASTNode2]
        );
        self::assertSame(<<<'GRAPHQL'
"My description."
enum MyEnum {
  "bar"
  A
  B @deprecated
  C @deprecated(reason: "baz")
}
GRAPHQL, SchemaPrinter::printType($enumType));
        self::assertSame($astNode, $enumType->astNode);
        self::assertSame([$extensionASTNode1, $extensionASTNode2], $enumType->extensionASTNodes);
    }

    public function testConstructEnumTypeFromIntPhpEnum(): void
    {
        $enumType = new PhpEnumType(IntPhpEnum::class);
        self::assertSame(<<<'GRAPHQL'
enum IntPhpEnum {
  A
}
GRAPHQL, SchemaPrinter::printType($enumType));
    }

    public function testConstructEnumTypeFromPhpEnumWithCustomName(): void
    {
        $enumType = new PhpEnumType(PhpEnum::class, 'CustomNamedPhpEnum');
        self::assertSame(<<<'GRAPHQL'
"foo"
enum CustomNamedPhpEnum {
  "bar"
  A
  B @deprecated
  C @deprecated(reason: "baz")
}
GRAPHQL, SchemaPrinter::printType($enumType));
    }

    public function testConstructEnumTypeFromPhpEnumWithDocBlockDescriptions(): void
    {
        $enumType = new PhpEnumType(DocBlockPhpEnum::class);
        self::assertSame(<<<'GRAPHQL'
"foo."
enum DocBlockPhpEnum {
  "preferred"
  A

  """
  multi
  line.
  """
  B
}
GRAPHQL, SchemaPrinter::printType($enumType));
    }

    public function testMultipleDescriptionsDisallowed(): void
    {
        self::expectExceptionObject(new \Exception(PhpEnumType::MULTIPLE_DESCRIPTIONS_DISALLOWED));
        new PhpEnumType(MultipleDescriptionsPhpEnum::class);
    }

    public function testMultipleDescriptionsDisallowedOnCase(): void
    {
        self::expectExceptionObject(new \Exception(PhpEnumType::MULTIPLE_DESCRIPTIONS_DISALLOWED));
        new PhpEnumType(MultipleDescriptionsCasePhpEnum::class);
    }

    public function testMultipleDeprecationsDisallowed(): void
    {
        self::expectExceptionObject(new \Exception(PhpEnumType::MULTIPLE_DEPRECATIONS_DISALLOWED));
        new PhpEnumType(MultipleDeprecationsPhpEnum::class);
    }

    public function testExecutesWithEnumTypeFromPhpEnum(): void
    {
        $enumType = new PhpEnumType(PhpEnum::class);
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'foo' => [
                        'type' => Type::nonNull($enumType),
                        'args' => [
                            'bar' => [
                                'type' => Type::nonNull($enumType),
                            ],
                        ],
                        'resolve' => static function ($_, array $args): PhpEnum {
                            $bar = $args['bar'];
                            self::assertSame(PhpEnum::A, $bar);

                            return $bar;
                        },
                    ],
                ],
            ]),
        ]);

        self::assertSame([
            'data' => [
                'foo' => 'A',
            ],
        ], GraphQL::executeQuery($schema, '{ foo(bar: A) }')->toArray());
    }

    public function testSerializesBackedEnumsByValue(): void
    {
        $enumType = new PhpEnumType(IntPhpEnum::class);
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'foo' => [
                        'type' => Type::nonNull($enumType),
                        'resolve' => static fn (): int => 1,
                    ],
                ],
            ]),
        ]);

        self::assertSame([
            'data' => [
                'foo' => 'A',
            ],
        ], GraphQL::executeQuery($schema, '{ foo }')->toArray());
    }

    public function testPreservesEnumCoercionWhenExtendingTheSchema(): void
    {
        $enum = new PhpEnumType(IntPhpEnum::class);
        $originalValue = $enum->getValue('A');
        self::assertNotNull($originalValue);
        $originalValue->description = 'Updated';
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => ['foo' => $enum],
            ]),
        ]);

        $extended = SchemaExtender::extend($schema, Parser::parse('extend type Query { bar: String }'));
        $type = $extended->getType('IntPhpEnum');
        self::assertInstanceOf(EnumType::class, $type);
        self::assertSame('A', $type->serialize(1));
        self::assertSame(IntPhpEnum::A, $type->parseValue(IntPhpEnum::A));
        $value = $type->getValue('A');
        self::assertNotSame($originalValue, $value);
        self::assertSame('Updated', $value->config['description'] ?? null);

        $extendedAgain = SchemaExtender::extend($extended, Parser::parse('extend enum IntPhpEnum { B }'));
        $extendedEnum = $extendedAgain->getType('IntPhpEnum');
        self::assertInstanceOf(EnumType::class, $extendedEnum);
        self::assertSame('B', $extendedEnum->serialize('B'));
        self::assertNull($enum->getValue('B'));
    }

    public function testAcceptsEnumFromVariableValues(): void
    {
        $enumType = new PhpEnumType(PhpEnum::class);

        $schema = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'foo' => [
                        'type' => Type::nonNull($enumType),
                        'args' => [
                            'bar' => [
                                'type' => Type::nonNull($enumType),
                            ],
                        ],
                        'resolve' => static function (bool $executeAgain, array $args, $context, ResolveInfo $resolveInfo) use (&$schema): PhpEnum {
                            $bar = $args['bar'];
                            self::assertSame(PhpEnum::A, $bar);

                            self::assertInstanceOf(Schema::class, $schema);

                            if ($executeAgain) {
                                $executionResult = GraphQL::executeQuery(
                                    $schema,
                                    'query ($bar: PhpEnum!) { foo(bar: $bar) }',
                                    false,
                                    null,
                                    $resolveInfo->variableValues
                                );
                                self::assertSame([
                                    'data' => [
                                        'foo' => 'A',
                                    ],
                                ], $executionResult->toArray(DebugFlag::RETHROW_INTERNAL_EXCEPTIONS));
                            }

                            return $bar;
                        },
                    ],
                ],
            ]),
        ]);

        $executionResult = GraphQL::executeQuery(
            $schema,
            'query ($bar: PhpEnum!) { foo(bar: $bar) }',
            true,
            null,
            ['bar' => 'A']
        );
        self::assertSame([
            'data' => [
                'foo' => 'A',
            ],
        ], $executionResult->toArray(DebugFlag::RETHROW_INTERNAL_EXCEPTIONS));
    }

    public function testFailsToSerializeNonEnum(): void
    {
        $enumType = new PhpEnumType(PhpEnum::class);
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'foo' => [
                        'type' => Type::nonNull($enumType),
                        'resolve' => static fn (): string => 'A',
                    ],
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ foo }');

        self::expectExceptionObject(new SerializationError('Cannot serialize value as enum: "A", expected instance of GraphQL\\Tests\\Type\\PhpEnumType\\PhpEnum.'));
        $result->toArray(DebugFlag::RETHROW_INTERNAL_EXCEPTIONS);
    }

    public function testFailsToSerializeNonEnumValue(): void
    {
        $enumType = new PhpEnumType(IntPhpEnum::class);
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'foo' => [
                        'type' => Type::nonNull($enumType),
                        'resolve' => static fn (): string => 'A',
                    ],
                ],
            ]),
        ]);

        $result = GraphQL::executeQuery($schema, '{ foo }');

        self::expectExceptionObject(new SerializationError('Cannot serialize value as enum: "A", expected instance or valid value of GraphQL\\Tests\\Type\\PhpEnumType\\IntPhpEnum.'));
        $result->toArray(DebugFlag::RETHROW_INTERNAL_EXCEPTIONS);
    }
}
