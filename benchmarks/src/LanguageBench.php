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
use Tally\Attribute\Warmup;

#[Warmup(1)]
class LanguageBench
{
    private Source $query;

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

        $introspectionQuery = Introspection::getIntrospectionQuery();
        $this->query = new Source(<<<GRAPHQL
            {$introspectionQuery}
            query DeeplyIndented {
            {$deeplyIndentedFields}}
            query BlockString { f(a: """{$blockString}""") }
            GRAPHQL);
        $this->introspectionQuery = Parser::parse($introspectionQuery);
        $this->cachedIntrospectionQuery = AST::toArray($this->introspectionQuery);
    }

    public function benchParseQuery(): void
    {
        Parser::parse($this->query);
    }

    public function benchPrintQuery(): void
    {
        Printer::doPrint($this->introspectionQuery);
    }

    public function benchVisitCachedQuery(): void
    {
        Visitor::visit(AST::fromArray($this->cachedIntrospectionQuery), [
            'enter' => static function (Node $node): void {},
            'leave' => static function (Node $node): void {},
        ]);
    }
}
