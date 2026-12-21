<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

/**
 * `Type`.
 */
class TypeCoordinateNode extends Node implements SchemaCoordinateNode
{
    public string $kind = NodeKind::TYPE_COORDINATE;

    public NameNode $name;
}
