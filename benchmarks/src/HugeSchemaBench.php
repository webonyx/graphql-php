<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Benchmarks\Utils\QueryGenerator;
use GraphQL\Benchmarks\Utils\SchemaGenerator;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use GraphQL\Validator\DocumentValidator;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class HugeSchemaBench
{
    private SchemaGenerator $schemaGenerator;

    private Schema $schema;

    private string $smallQuery;

    #[Before]
    public function setUp(): void
    {
        mt_srand(1);
        $this->schemaGenerator = new SchemaGenerator([
            'totalTypes' => 600,
            'fieldsPerType' => 8,
            'listFieldsPerType' => 2,
            'nestingLevel' => 10,
        ]);

        $this->schema = $this->schemaGenerator->buildSchema();

        $queryBuilder = new QueryGenerator($this->schema, 0.05);
        $this->smallQuery = $queryBuilder->buildQuery();
    }

    #[Expected(instructions: '130.8M', cycles: '241.9M', memory: '4.107MiB')]
    public function benchSchema(): void
    {
        $this->schemaGenerator
            ->buildSchema()
            ->getTypeMap();
    }

    #[Expected(instructions: '9.659K', cycles: '15.07K', memory: '800B')]
    public function benchSchemaLazy(): void
    {
        $this->createLazySchema();
    }

    #[Expected(instructions: '52.43M', cycles: '66.79M', memory: '401.6KiB')]
    public function benchParseAndValidateSmallQuery(): void
    {
        DocumentValidator::validate($this->schema, Parser::parse($this->smallQuery));
    }

    #[Expected(instructions: '71.36M', cycles: '92.33M', memory: '527.8KiB')]
    public function benchSmallQuery(): void
    {
        GraphQL::executeQuery($this->schema, $this->smallQuery);
    }

    #[Expected(instructions: '76.36M', cycles: '98.78M', memory: '527.8KiB')]
    public function benchSmallQueryLazy(): void
    {
        $schema = $this->createLazySchema();
        GraphQL::executeQuery($schema, $this->smallQuery);
    }

    private function createLazySchema(): Schema
    {
        return new Schema(
            (new SchemaConfig())
                ->setQuery($this->schemaGenerator->buildQueryType())
                ->setTypeLoader(fn (string $name): Type => $this->schemaGenerator->loadType($name))
        );
    }
}
