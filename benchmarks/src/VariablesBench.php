<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
use GraphQL\Type\Definition\EnumType;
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
        $order = new EnumType([
            'name' => 'Order',
            'values' => ['ASC', 'DESC'],
        ]);
        $this->schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'search' => [
                        'type' => Type::int(),
                        'args' => [
                            'query' => Type::nonNull(Type::string()),
                            'order' => $order,
                            'filters' => Type::listOf(Type::nonNull($filter)),
                        ],
                        'resolve' => static fn (): int => 0,
                    ],
                ],
            ]),
        ]);
        $this->variables = [
            'query' => 'foo',
            'order' => 'DESC',
            'filters' => array_map(
                static fn (int $i): array => ['field' => "field{$i}", 'values' => range($i, $i + 9)],
                range(1, 100),
            ),
        ];
    }

    #[Expected(instructions: '9.968M', cycles: '11.01M', memory: '88.52KiB')]
    public function benchExecute(): void
    {
        GraphQL::executeQuery(
            $this->schema,
            'query ($query: String!, $order: Order, $filters: [Filter!]) { search(query: $query, order: $order, filters: $filters) }',
            null,
            null,
            $this->variables,
        );
    }
}
