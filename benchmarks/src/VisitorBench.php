<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Parser;
use GraphQL\Language\Visitor;
use GraphQL\Type\Introspection;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class VisitorBench
{
    private DocumentNode $introspectionAST;

    private DocumentNode $nestedAST;

    #[Before]
    public function setUp(): void
    {
        $this->introspectionAST = Parser::parse(Introspection::getIntrospectionQuery());

        $this->nestedAST = Parser::parse('
            query NestedQuery {
              hero {
                name
                friends {
                  name
                  appearsIn
                  friends {
                    name
                    friends {
                      name
                      appearsIn
                    }
                  }
                }
              }
            }

            fragment HumanFields on Human {
              name
              homePlanet
              friends {
                name
              }
            }
        ');
    }

    #[Expected(instructions: '2.417M', cycles: '2.507M', memory: '12.99KiB')]
    public function benchVisitIntrospectionWithEnterLeave(): void
    {
        Visitor::visit($this->introspectionAST, [
            'enter' => static function (Node $node): void {},
            'leave' => static function (Node $node): void {},
        ]);
    }

    #[Expected(instructions: '2.354M', cycles: '2.455M', memory: '14.09KiB')]
    public function benchVisitIntrospectionWithKindMap(): void
    {
        Visitor::visit($this->introspectionAST, [
            NodeKind::FIELD => [
                'enter' => static function (Node $node): void {},
                'leave' => static function (Node $node): void {},
            ],
            NodeKind::NAME => [
                'enter' => static function (Node $node): void {},
                'leave' => static function (Node $node): void {},
            ],
            NodeKind::SELECTION_SET => [
                'enter' => static function (Node $node): void {},
                'leave' => static function (Node $node): void {},
            ],
        ]);
    }

    #[Expected(instructions: '2.209M', cycles: '2.296M', memory: '12.99KiB')]
    public function benchVisitIntrospectionWithKindCallable(): void
    {
        Visitor::visit($this->introspectionAST, [
            NodeKind::FIELD => static function (Node $node): void {},
            NodeKind::NAME => static function (Node $node): void {},
            NodeKind::SELECTION_SET => static function (Node $node): void {},
        ]);
    }

    #[Expected(instructions: '2.378M', cycles: '2.482M', memory: '13.73KiB')]
    public function benchVisitIntrospectionWithEnterLeaveMap(): void
    {
        Visitor::visit($this->introspectionAST, [
            'enter' => [
                NodeKind::FIELD => static function (Node $node): void {},
                NodeKind::NAME => static function (Node $node): void {},
            ],
            'leave' => [
                NodeKind::FIELD => static function (Node $node): void {},
                NodeKind::NAME => static function (Node $node): void {},
            ],
        ]);
    }

    #[Expected(instructions: '550.9K', cycles: '576.3K', memory: '9.688KiB')]
    public function benchVisitNestedWithEnterLeave(): void
    {
        Visitor::visit($this->nestedAST, [
            'enter' => static function (Node $node): void {},
            'leave' => static function (Node $node): void {},
        ]);
    }
}
