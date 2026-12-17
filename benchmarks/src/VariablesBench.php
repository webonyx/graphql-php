<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class VariablesBench
{
    private Schema $schema;

    /** @var array<string, mixed> */
    private array $variables;

    #[Before]
    public function setUp(): void
    {
        $filter = new InputObjectType([
            'name' => 'Filter',
            'fields' => [
                'field' => Type::nonNull(Type::string()),
                'values' => Type::listOf(Type::nonNull(Type::int())),
            ],
        ]);
        $this->schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'search' => [
                        'type' => Type::int(),
                        'args' => [
                            'filters' => Type::listOf(Type::nonNull($filter)),
                        ],
                        'resolve' => static fn (): int => 0,
                    ],
                ],
            ]),
        ]);
        $this->variables = [
            'filters' => array_map(
                static fn (int $i): array => ['field' => "field{$i}", 'values' => range($i, $i + 9)],
                range(1, 100),
            ),
        ];
    }

    #[Expected(instructions: '9.056M', cycles: '9.861M', memory: '85.02KiB')]
    public function benchListVariables(): void
    {
        GraphQL::executeQuery(
            $this->schema,
            'query ($filters: [Filter!]) { search(filters: $filters) }',
            null,
            null,
            $this->variables,
        );
    }
}
