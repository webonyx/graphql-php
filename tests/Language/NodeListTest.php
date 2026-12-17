<?php declare(strict_types=1);

namespace GraphQL\Tests\Language;

use GraphQL\Error\InvariantViolation;
use GraphQL\Language\AST\NameNode;
use GraphQL\Language\AST\NodeList;
use PHPUnit\Framework\TestCase;

final class NodeListTest extends TestCase
{
    public function testConvertArrayToASTNode(): void
    {
        $nameNode = new NameNode(['value' => 'bar']);

        $nodeList = new NodeList([$nameNode->toArray()]);

        self::assertEquals($nameNode, $nodeList->get(0));
    }

    public function testCloneDeep(): void
    {
        $nameNode = new NameNode(['value' => 'bar']);

        $nodeList = new NodeList([
            $nameNode->toArray(),
            $nameNode,
        ]);

        $cloned = $nodeList->cloneDeep();

        self::assertNotSameButEquals($nodeList->get(0), $cloned->get(0));
        self::assertNotSameButEquals($nodeList->get(1), $cloned->get(1));
    }

    private static function assertNotSameButEquals(object $node, object $clone): void
    {
        self::assertNotSame($node, $clone);
        self::assertEquals($node, $clone);
    }

    public function testThrowsOnInvalidArrays(): void
    {
        // @phpstan-ignore-next-line Wrong on purpose
        $nodeList = new NodeList([['not a valid array representation of an AST node']]);

        $this->expectException(InvariantViolation::class);
        iterator_to_array($nodeList);
    }

    public function testAddNodes(): void
    {
        /** @var NodeList<NameNode> $nodeList */
        $nodeList = new NodeList([]);
        self::assertCount(0, $nodeList);

        $nodeList->add(new NameNode(['value' => 'foo']));
        self::assertCount(1, $nodeList);

        $nodeList->add(new NameNode(['value' => 'bar']));
        self::assertCount(2, $nodeList);
    }

    public function testUnsetDoesNotBreakList(): void
    {
        $foo = new NameNode(['value' => 'foo']);
        $bar = new NameNode(['value' => 'bar']);
        $baz = new NameNode(['value' => 'baz']);

        $nodeList = new NodeList([$foo, $bar, $baz]);
        $nodeList->unset(0);

        self::assertTrue($nodeList->has(0));
        self::assertSame($bar, $nodeList->get(0));
        self::assertSame($baz, $nodeList->get(1));
        self::assertFalse($nodeList->has(2));
    }

    public function testUnsetIgnoresMissingOffsets(): void
    {
        $foo = new NameNode(['value' => 'foo']);
        $bar = new NameNode(['value' => 'bar']);

        $nodeList = new NodeList([$foo, $bar]);
        $nodeList->unset(-1);
        $nodeList->unset(-10);
        $nodeList->unset(2);

        self::assertCount(2, $nodeList);
        self::assertSame($foo, $nodeList->get(0));
        self::assertSame($bar, $nodeList->get(1));
    }
}
