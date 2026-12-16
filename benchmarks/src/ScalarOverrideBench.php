<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class ScalarOverrideBench
{
    private Schema $schemaBaseline;

    private Schema $schemaTypes;

    #[Before]
    public function setUp(): void
    {
        $uppercaseString = new CustomScalarType([
            'name' => Type::STRING,
            'serialize' => static function ($value): string {
                assert(is_string($value), 'The benchmark only resolves strings.');

                return strtoupper($value);
            },
        ]);

        $queryTypeBaseline = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
            ],
        ]);
        $this->schemaBaseline = new Schema([
            'query' => $queryTypeBaseline,
        ]);

        $queryTypeTypes = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'greeting' => [
                    'type' => Type::string(),
                    'resolve' => static fn (): string => 'hello world',
                ],
            ],
        ]);
        $this->schemaTypes = new Schema([
            'query' => $queryTypeTypes,
            'types' => [$uppercaseString],
        ]);
    }

    #[Expected(instructions: '669', cycles: '1.249K', memory: '0B')]
    public function benchGetTypeWithoutOverride(): void
    {
        $this->schemaBaseline->getType('String');
    }

    #[Expected(instructions: '669', cycles: '1.249K', memory: '0B')]
    public function benchGetTypeWithTypesOverride(): void
    {
        $this->schemaTypes->getType('String');
    }

    #[Expected(instructions: '875.5K', cycles: '1.126M', memory: '71.37KiB')]
    public function benchExecuteWithoutOverride(): void
    {
        GraphQL::executeQuery($this->schemaBaseline, '{ greeting }');
    }

    #[Expected(instructions: '876.2K', cycles: '1.127M', memory: '71.37KiB')]
    public function benchExecuteWithTypesOverride(): void
    {
        GraphQL::executeQuery($this->schemaTypes, '{ greeting }');
    }
}
