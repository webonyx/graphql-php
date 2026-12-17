<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class LargeResultBench
{
    private Schema $schema;

    private DocumentNode $query;

    #[Before]
    public function setUp(): void
    {
        $product = new ObjectType([
            'name' => 'Product',
            'fields' => [
                'id' => Type::nonNull(Type::id()),
                'name' => Type::nonNull(Type::string()),
                'description' => Type::string(),
                'price' => Type::nonNull(Type::float()),
                'stock' => Type::int(),
                'active' => Type::nonNull(Type::boolean()),
                'tags' => Type::nonNull(Type::listOf(Type::nonNull(Type::string()))),
                'rating' => Type::float(),
            ],
        ]);

        $products = [];
        for ($i = 0; $i < 1000; ++$i) {
            $products[] = [
                'id' => "product-{$i}",
                'name' => "Product {$i}",
                'description' => 'A product',
                'price' => 9.99,
                'stock' => $i,
                'active' => true,
                'tags' => ['a', 'b'],
                'rating' => 4.5,
            ];
        }

        $this->schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'products' => [
                        'type' => Type::nonNull(Type::listOf(Type::nonNull($product))),
                        'resolve' => static fn (): array => $products,
                    ],
                ],
            ]),
        ]);
        $this->query = Parser::parse('{ products { id name description price stock active tags rating } }');
    }

    #[Expected(instructions: '200.2M', cycles: '273.6M', memory: '613.4KiB')]
    public function benchExecute(): void
    {
        GraphQL::executeQuery($this->schema, $this->query);
    }
}
