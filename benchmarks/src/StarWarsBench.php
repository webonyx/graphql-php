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

    #[Expected(instructions: '40.66K', cycles: '61.26K', memory: '17.55KiB')]
    public function benchSchema(): void
    {
        StarWarsSchema::build();
    }

    #[Expected(instructions: '1.568M', cycles: '2.008M', memory: '86.32KiB')]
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

    #[Expected(instructions: '3.373M', cycles: '4.473M', memory: '90.95KiB')]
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

    #[Expected(instructions: '3.449M', cycles: '4.305M', memory: '102.1KiB')]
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

    #[Expected(instructions: '3.253M', cycles: '4.054M', memory: '101.8KiB')]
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

    #[Expected(instructions: '38.49M', cycles: '52.59M', memory: '231.0KiB')]
    public function benchStarWarsIntrospectionQuery(): void
    {
        GraphQL::executeQuery(
            StarWarsSchema::build(),
            $this->introQuery
        );
    }
}
