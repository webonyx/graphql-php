<?php declare(strict_types=1);

namespace GraphQL\Tests\Executor;

use GraphQL\Executor\Executor;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use PHPUnit\Framework\TestCase;

final class RawVariableValuesTest extends TestCase
{
    public function testResolverSeesVariablesAsProvidedByTheClient(): void
    {
        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'field' => [
                        'type' => Type::string(),
                        'args' => [
                            'color' => ['type' => new EnumType([
                                'name' => 'Color',
                                'values' => ['RED' => ['value' => 'internal-red']],
                            ])],
                            'omitted' => ['type' => Type::string()],
                        ],
                        'resolve' => static function ($_, array $args, $__, ResolveInfo $info) use (&$seen): ?string {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute(
            $schema,
            Parser::parse('query ($color: Color, $omitted: String) { field(color: $color, omitted: $omitted) }'),
            null,
            null,
            ['color' => 'RED']
        );

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertSame(['color' => 'RED'], $seen->rawVariableValues);
        self::assertSame(['color' => 'internal-red'], $seen->variableValues);
    }
}
