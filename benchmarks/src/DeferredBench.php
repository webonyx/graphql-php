<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Deferred;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class DeferredBench
{
    private Schema $schema;

    #[Before]
    public function setUp(): void
    {
        $author = new ObjectType([
            'name' => 'Author',
            'fields' => [
                'name' => [
                    'type' => Type::string(),
                    'resolve' => static fn (int $id): Deferred => new Deferred(static fn (): string => "Author {$id}"),
                ],
            ],
        ]);
        $book = new ObjectType([
            'name' => 'Book',
            'fields' => [
                'title' => [
                    'type' => Type::string(),
                    'resolve' => static fn (int $id): string => "Book {$id}",
                ],
                'author' => [
                    'type' => $author,
                    'resolve' => static fn (int $id): Deferred => new Deferred(static fn (): int => $id),
                ],
            ],
        ]);
        $this->schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'books' => [
                        'type' => Type::listOf($book),
                        'resolve' => static fn (): array => range(1, 500),
                    ],
                ],
            ]),
        ]);
    }

    #[Expected(instructions: '116.9M', cycles: '165.3M', memory: '9.284MiB')]
    public function benchExecute(): void
    {
        GraphQL::executeQuery($this->schema, '{ books { title author { name } } }');
    }
}
