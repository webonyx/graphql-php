<?php declare(strict_types=1);

namespace GraphQL\Tests\Executor;

use GraphQL\Executor\ReferenceExecutor;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use PHPUnit\Framework\TestCase;

final class DisableLeafSerializationTest extends TestCase
{
    protected function tearDown(): void
    {
        // The flag is static, always restore the safe default for other tests.
        ReferenceExecutor::setDisableLeafSerialization(false);

        parent::tearDown();
    }

    private function schemaWithIntResolver(mixed $resolvedValue): Schema
    {
        return new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'field' => [
                        'type' => Type::int(),
                        'resolve' => static fn (): mixed => $resolvedValue,
                    ],
                ],
            ]),
        ]);
    }

    public function testLeafValuesAreValidatedByDefault(): void
    {
        self::assertFalse(ReferenceExecutor::$disableLeafSerialization);

        $result = GraphQL::executeQuery(
            $this->schemaWithIntResolver('not-an-int'),
            '{ field }'
        );

        self::assertNotEmpty($result->errors);
        self::assertSame(['field' => null], $result->data);
    }

    public function testDisablingLeafSerializationTrustsResolvedValue(): void
    {
        ReferenceExecutor::setDisableLeafSerialization(true);

        $result = GraphQL::executeQuery(
            $this->schemaWithIntResolver('not-an-int'),
            '{ field }'
        );

        self::assertSame([], $result->errors);
        // The raw, otherwise invalid, resolver value is returned untouched
        // instead of being rejected by IntType::serialize().
        self::assertSame(['field' => 'not-an-int'], $result->data);
    }

    public function testDisablingLeafSerializationStillReturnsValidValues(): void
    {
        ReferenceExecutor::setDisableLeafSerialization();

        $result = GraphQL::executeQuery(
            $this->schemaWithIntResolver(42),
            '{ field }'
        );

        self::assertSame([], $result->errors);
        self::assertSame(['field' => 42], $result->data);
    }

    public function testValidationResumesWhenFlagIsTurnedOffAgain(): void
    {
        ReferenceExecutor::setDisableLeafSerialization(true);
        ReferenceExecutor::setDisableLeafSerialization(false);

        $result = GraphQL::executeQuery(
            $this->schemaWithIntResolver('not-an-int'),
            '{ field }'
        );

        self::assertNotEmpty($result->errors);
        self::assertSame(['field' => null], $result->data);
    }
}
