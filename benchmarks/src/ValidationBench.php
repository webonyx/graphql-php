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

    #[Expected(instructions: '829.4K', cycles: '1.037M', memory: '69.78KiB')]
    public function benchHeroQuery(): void
    {
        DocumentValidator::validate($this->schema, $this->heroQuery);
    }

    #[Expected(instructions: '10.31M', cycles: '12.98M', memory: '76.38KiB')]
    public function benchIntrospectionQuery(): void
    {
        DocumentValidator::validate($this->schema, $this->introspectionQuery);
    }
}
