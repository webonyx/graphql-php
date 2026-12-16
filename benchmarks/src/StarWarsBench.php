<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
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
class StarWarsBench
{
    private Schema $schema;

    private DocumentNode $introspectionQuery;

    #[Before]
    public function setUp(): void
    {
        $this->schema = StarWarsSchema::build();
        $this->introspectionQuery = Parser::parse(Introspection::getIntrospectionQuery());
    }

    #[Expected(instructions: '5.898M', cycles: '7.596M', memory: '94.66KiB')]
    public function benchQuery(): void
    {
        GraphQL::executeQuery($this->schema, /** @lang GraphQL */ '
        query StarWars {
          hero {
            name
            friends {
              name
              appearsIn
              friends {
                name
              }
            }
          }
          luke: human(id: "1000") {
            ...HumanFragment
          }
          leia: human(id: "1003") {
            ...CharacterFragment
          }
        }

        fragment HumanFragment on Human {
          name
          homePlanet
        }

        fragment CharacterFragment on Character {
          name
        }
        ');
    }

    #[Expected(instructions: '2.879M', cycles: '3.616M', memory: '86.27KiB')]
    public function benchVariables(): void
    {
        GraphQL::executeQuery(
            $this->schema,
            /** @lang GraphQL */
            '
            query Variables($episode: Episode, $id: String!) {
              hero(episode: $episode) {
                name
              }
              human(id: $id) {
                name
              }
            }
            ',
            null,
            null,
            [
                'episode' => 'EMPIRE',
                'id' => '1000',
            ]
        );
    }

    #[Expected(instructions: '38.98M', cycles: '53.08M', memory: '222.7KiB')]
    public function benchIntrospectionQuery(): void
    {
        GraphQL::executeQuery($this->schema, Introspection::getIntrospectionQuery());
    }

    #[Expected(instructions: '10.44M', cycles: '13.07M', memory: '120.3KiB')]
    public function benchValidateIntrospectionQuery(): void
    {
        DocumentValidator::validate($this->schema, $this->introspectionQuery);
    }
}
