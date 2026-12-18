<?php declare(strict_types=1);

namespace GraphQL\Tests\Utils;

use GraphQL\Error\Error;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\ListValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\VariableDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use GraphQL\Language\Visitor;
use GraphQL\Utils\AST;
use PHPUnit\Framework\TestCase;

final class AstFromArrayTest extends TestCase
{
    public function testFromArray(): void
    {
        $res = AST::fromArray([
            'kind' => 'VariableDefinition',
            'directives' => [],
        ]);
        self::assertInstanceOf(VariableDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'OperationDefinition',
            'directives' => [],
        ]);
        self::assertInstanceOf(OperationDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
        self::assertEquals(new NodeList([]), $res->variableDefinitions);

        $res = AST::fromArray([
            'kind' => 'Field',
            'directives' => [],
            'arguments' => [],
        ]);
        self::assertInstanceOf(FieldNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
        self::assertEquals(new NodeList([]), $res->arguments);

        $res = AST::fromArray([
            'kind' => 'FragmentSpread',
            'directives' => [],
        ]);
        self::assertInstanceOf(FragmentSpreadNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'FragmentDefinition',
            'directives' => [],
        ]);
        self::assertInstanceOf(FragmentDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'InlineFragment',
            'directives' => [],
        ]);
        self::assertInstanceOf(InlineFragmentNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
    }

    public function testFromOptimizedArray(): void
    {
        $res = AST::fromArray([
            'kind' => 'VariableDefinition',
        ]);
        self::assertInstanceOf(VariableDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'OperationDefinition',
        ]);
        self::assertInstanceOf(OperationDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
        self::assertEquals(new NodeList([]), $res->variableDefinitions);

        $res = AST::fromArray([
            'kind' => 'Field',
        ]);
        self::assertInstanceOf(FieldNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
        self::assertEquals(new NodeList([]), $res->arguments);

        $res = AST::fromArray([
            'kind' => 'FragmentSpread',
        ]);
        self::assertInstanceOf(FragmentSpreadNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'FragmentDefinition',
        ]);
        self::assertInstanceOf(FragmentDefinitionNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);

        $res = AST::fromArray([
            'kind' => 'InlineFragment',
        ]);
        self::assertInstanceOf(InlineFragmentNode::class, $res);
        self::assertEquals(new NodeList([]), $res->directives);
    }

    public function testRestoresSourceInEveryLocation(): void
    {
        $source = new Source('{ foo(bar: [1, 2]) }');
        $document = AST::fromArray(Parser::parse($source)->toArray(), $source);

        $locations = [];
        Visitor::visit($document, [
            'enter' => static function (Node $node) use (&$locations): void {
                $locations[] = $node->loc;
            },
        ]);

        self::assertCount(10, $locations);
        foreach ($locations as $location) {
            self::assertNotNull($location);
            self::assertSame($source, $location->source);
        }
    }

    public function testComputesErrorLocationsFromRestoredSource(): void
    {
        $source = new Source('{ foo(bar: [1, 2]) }');
        $document = AST::fromArray(Parser::parse($source)->toArray(), $source);
        self::assertInstanceOf(DocumentNode::class, $document);

        $operation = $document->definitions[0];
        self::assertInstanceOf(OperationDefinitionNode::class, $operation);
        $field = $operation->selectionSet->selections[0];
        self::assertInstanceOf(FieldNode::class, $field);
        $list = $field->arguments[0]->value;
        self::assertInstanceOf(ListValueNode::class, $list);

        $error = new Error('Error at the last list item.', [$list->values[1]]);
        self::assertEquals([new SourceLocation(1, 16)], $error->getLocations());
    }

    public function testKeepsNodesInListsWithSource(): void
    {
        $source = new Source('{ foo }');
        $field = Parser::parse($source)->definitions[0];

        $document = AST::fromArray([
            'kind' => 'Document',
            'definitions' => [$field],
        ], $source);
        self::assertInstanceOf(DocumentNode::class, $document);

        self::assertSame($field, $document->definitions[0]);
    }

    public function testOmitsSourceByDefault(): void
    {
        $document = AST::fromArray(Parser::parse('{ foo }')->toArray());
        self::assertInstanceOf(DocumentNode::class, $document);

        self::assertNotNull($document->loc);
        self::assertNull($document->loc->source);
    }
}
