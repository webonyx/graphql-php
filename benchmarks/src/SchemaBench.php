<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Benchmarks\Utils\SchemaGenerator;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Introspection;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildClientSchema;
use GraphQL\Utils\BuildSchema;
use GraphQL\Utils\SchemaExtender;
use GraphQL\Utils\SchemaPrinter;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class SchemaBench
{
    private Schema $schema;

    private string $sdl;

    private DocumentNode $schemaDocument;

    /** @var array<string, mixed> */
    private array $introspection;

    private DocumentNode $extension;

    #[Before]
    public function setUp(): void
    {
        mt_srand(1);
        $this->schema = (new SchemaGenerator([]))->buildSchema();
        $this->sdl = SchemaPrinter::doPrint($this->schema);
        $this->schemaDocument = Parser::parse($this->sdl);
        $this->introspection = Introspection::fromSchema($this->schema);
        $queryType = $this->schema->getQueryType();
        assert($queryType instanceof ObjectType, 'The generator always builds a query type.');
        $this->extension = Parser::parse(/** @lang GraphQL */ "
        extend type {$queryType->name} {
          added: Added
        }

        type Added {
          id: ID
        }
        ");
    }

    #[Expected(instructions: '240.7M', cycles: '346.2M', memory: '4.308MiB')]
    public function benchParseSDL(): void
    {
        Parser::parse($this->sdl);
    }

    #[Expected(instructions: '306.4M', cycles: '377.4M', memory: '3.018MiB')]
    public function benchBuildFromSDL(): void
    {
        BuildSchema::buildAST($this->schemaDocument)->assertValid();
    }

    #[Expected(instructions: '58.04M', cycles: '72.18M', memory: '2.966MiB')]
    public function benchBuildFromIntrospection(): void
    {
        BuildClientSchema::build($this->introspection)->assertValid();
    }

    #[Expected(instructions: '63.86M', cycles: '79.42M', memory: '3.110MiB')]
    public function benchExtend(): void
    {
        SchemaExtender::extend($this->schema, $this->extension)->assertValid();
    }

    #[Expected(instructions: '10.84M', cycles: '12.30M', memory: '264.1KiB')]
    public function benchPrint(): void
    {
        SchemaPrinter::doPrint($this->schema);
    }
}
