<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\Parser;
use GraphQL\Language\Printer;
use GraphQL\Language\Source;
use GraphQL\Language\Visitor;
use GraphQL\Type\Introspection;
use GraphQL\Utils\AST;
use Tally\Attribute\Before;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class LanguageBench
{
    private Source $query;

    private Source $introspectionSource;

    private DocumentNode $introspectionQuery;

    /** @var array<string, mixed> */
    private array $cachedIntrospectionQuery;

    #[Before]
    public function setUp(): void
    {
        $indent = str_repeat("\t", 16);
        $deeplyIndentedFields = '';
        for ($i = 0; $i < 200; ++$i) {
            $deeplyIndentedFields .= "{$indent}field{$i}(arg: \"{$i}\")\n";
        }

        $blockString = str_repeat("\n  é", 1000);
        $escapedString = str_repeat('caf\u00e9 \uD83C\uDF7A \u{1F37A}\n', 200);

        $introspectionQuery = Introspection::getIntrospectionQuery();
        $this->query = new Source(<<<GRAPHQL
            {$introspectionQuery}
            query DeeplyIndented {
            {$deeplyIndentedFields}}
            query BlockString { f(a: """{$blockString}""") }
            query EscapedString { f(a: "{$escapedString}") }
            GRAPHQL);
        $this->introspectionSource = new Source($introspectionQuery);
        $this->introspectionQuery = Parser::parse($this->introspectionSource);
        $this->cachedIntrospectionQuery = AST::toArray($this->introspectionQuery);
    }

    #[Expected(instructions: '37.14M', cycles: '45.05M', memory: '790.0KiB')]
    public function benchParseQuery(): void
    {
        Parser::parse($this->query);
    }

    #[Expected(instructions: '1.307M', cycles: '1.530M', memory: '11.09KiB')]
    public function benchPrintQuery(): void
    {
        Printer::doPrint($this->introspectionQuery);
    }

    #[Expected(instructions: '3.951M', cycles: '4.635M', memory: '80.90KiB')]
    public function benchVisitCachedQuery(): void
    {
        Visitor::visit(AST::fromArray($this->cachedIntrospectionQuery), [
            'enter' => static function (Node $node): void {},
            'leave' => static function (Node $node): void {},
        ]);
    }

    #[Expected(instructions: '4.055M', cycles: '4.303M', memory: '80.90KiB')]
    public function benchVisitCachedQueryWithSource(): void
    {
        Visitor::visit(AST::fromArray($this->cachedIntrospectionQuery, $this->introspectionSource), [
            'enter' => static function (Node $node): void {},
            'leave' => static function (Node $node): void {},
        ]);
    }
}
