<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\OverlappingFieldsCanBeMerged;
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

    #[Expected(instructions: '45.01M', cycles: '58.68M', memory: '654.6KiB')]
    public function benchConflictingArguments300(): void
    {
        $fields = implode(' ', array_map(static fn (int $i): string => "f(x: \"{$i}\")", range(1, 300)));
        $this->validateWithRule('type Query { f(x: String): String }', "{ {$fields} }");
    }

    #[Expected(instructions: '101.1M', cycles: '129.8M', memory: '1.313MiB')]
    public function benchRepeatedSubSelections400(): void
    {
        $this->validateWithRule('type Query { node: Node } type Node { id: ID }', '{ ' . str_repeat('node { __typename } ', 400) . '}');
    }

    #[Expected(instructions: '1.257B', cycles: '1.465B', memory: '7.486MiB')]
    public function benchFragmentPairs400(): void
    {
        $spreads = implode(' ', array_map(static fn (int $i): string => "...F{$i}", range(1, 400)));
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment F{$i} on Query { hello }", range(1, 400)));
        $this->validateWithRule('type Query { hello: String }', "{ {$spreads} } {$fragments}");
    }

    #[Expected(instructions: '731.4M', cycles: '803.3M', memory: '2.224MiB')]
    public function benchFragmentFanOut45(): void
    {
        $leafSpreads = implode(' ', array_map(static fn (int $j): string => "...L{$j}", range(1, 45)));
        $leafFragments = implode(' ', array_map(static fn (int $j): string => "fragment L{$j} on U { a b }", range(1, 45)));
        $midFragments = implode(' ', array_map(static fn (int $i): string => "fragment M{$i} on U { c {$leafSpreads} }", range(1, 45)));
        $midSpreads = implode(' ', array_map(static fn (int $i): string => "...M{$i}", range(1, 45)));
        $this->validateWithRule('type Query { u: U } type U { a: String, b: String, c: String }', "{ u { {$midSpreads} } } {$midFragments} {$leafFragments}");
    }

    private function validateWithRule(string $schema, string $query): void
    {
        DocumentValidator::validate(BuildSchema::build($schema), Parser::parse($query), [new OverlappingFieldsCanBeMerged()]);
    }

    private function validateRepeatedFields(int $count): void
    {
        $query = '{ ' . str_repeat('hello ', $count) . '}';
        $document = Parser::parse($query);
        DocumentValidator::validate($this->schema, $document);
    }
}
