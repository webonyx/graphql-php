<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class OverlappingFieldsCanBeMergedBench
{
    private Schema $schema;

    public function __construct()
    {
        $this->schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'hello' => ['type' => Type::string()],
                ],
            ]),
        ]);
    }

    #[Expected(instructions: '14.61M', cycles: '18.51M', memory: '152.3KiB')]
    public function benchRepeatedFields100(): void
    {
        $this->validateRepeatedFields(100);
    }

    #[Expected(instructions: '70.55M', cycles: '89.63M', memory: '547.6KiB')]
    public function benchRepeatedFields500(): void
    {
        $this->validateRepeatedFields(500);
    }

    #[Expected(instructions: '142.8M', cycles: '181.6M', memory: '1.018MiB')]
    public function benchRepeatedFields1000(): void
    {
        $this->validateRepeatedFields(1000);
    }

    #[Expected(instructions: '286.1M', cycles: '362.7M', memory: '1.977MiB')]
    public function benchRepeatedFields2000(): void
    {
        $this->validateRepeatedFields(2000);
    }

    #[Expected(instructions: '432.0M', cycles: '548.8M', memory: '3.018MiB')]
    public function benchRepeatedFields3000(): void
    {
        $this->validateRepeatedFields(3000);
    }

    private function validateRepeatedFields(int $count): void
    {
        $query = '{ ' . str_repeat('hello ', $count) . '}';
        $document = Parser::parse($query);
        DocumentValidator::validate($this->schema, $document);
    }
}
