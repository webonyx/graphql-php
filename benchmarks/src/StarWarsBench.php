<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\GraphQL;
use GraphQL\Tests\StarWarsSchema;
use GraphQL\Type\Introspection;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class StarWarsBench
{
    private string $introQuery;

    #[Before]
    public function setIntroQuery(): void
    {
        $this->introQuery = Introspection::getIntrospectionQuery();
    }

    #[Expected(instructions: '38.37K', cycles: '58.09K', memory: '14.92KiB')]
    public function benchSchema(): void
    {
        StarWarsSchema::build();
    }

    #[Expected(instructions: '1.604M', cycles: '2.038M', memory: '88.45KiB')]
    public function benchHeroQuery(): void
    {
        $q = '
        query HeroNameQuery {
          hero {
            name
          }
        }
        ';

        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $q
        );
    }

    #[Expected(instructions: '3.451M', cycles: '4.540M', memory: '96.39KiB')]
    public function benchNestedQuery(): void
    {
        $q = '
        query NestedQuery {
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
        }
        ';
        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $q
        );
    }

    #[Expected(instructions: '3.508M', cycles: '4.428M', memory: '104.9KiB')]
    public function benchQueryWithFragment(): void
    {
        $q = '
        query UseFragment {
          luke: human(id: "1000") {
            ...HumanFragment
          }
          leia: human(id: "1003") {
            ...HumanFragment
          }
        }

        fragment HumanFragment on Human {
          name
          homePlanet
        }
        ';

        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $q
        );
    }

    #[Expected(instructions: '3.310M', cycles: '4.164M', memory: '104.7KiB')]
    public function benchQueryWithInterfaceFragment(): void
    {
        $q = '
        query UseInterfaceFragment {
          luke: human(id: "1000") {
            ...CharacterFragment
          }
          leia: human(id: "1003") {
            ...CharacterFragment
          }
        }

        fragment CharacterFragment on Character {
          name
        }
        ';

        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $q
        );
    }

    #[Expected(instructions: '39.42M', cycles: '53.56M', memory: '230.3KiB')]
    public function benchStarWarsIntrospectionQuery(): void
    {
        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $this->introQuery
        );
    }
}
