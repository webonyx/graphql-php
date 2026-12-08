<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\Parser;
use GraphQL\Tests\StarWarsSchema;
use GraphQL\Type\Introspection;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class ValidationBench
{
    private Schema $schema;

    private DocumentNode $heroQuery;

    private DocumentNode $introspectionQuery;

    #[Before]
    public function setUp(): void
    {
        $this->schema = StarWarsSchema::build();
        $this->heroQuery = Parser::parse('{ hero { name } }');
        $this->introspectionQuery = Parser::parse(Introspection::getIntrospectionQuery());
    }

    #[Expected(instructions: '849.9K', cycles: '1.069M', memory: '73.92KiB')]
    public function benchHeroQuery(): void
    {
        DocumentValidator::validate($this->schema, $this->heroQuery);
    }

    #[Expected(instructions: '10.37M', cycles: '13.12M', memory: '118.5KiB')]
    public function benchIntrospectionQuery(): void
    {
        DocumentValidator::validate($this->schema, $this->introspectionQuery);
    }
}
