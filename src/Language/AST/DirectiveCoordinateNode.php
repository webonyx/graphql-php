<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

/**
 * `@directive`.
 */
class DirectiveCoordinateNode extends Node implements SchemaCoordinateNode
{
    public string $kind = NodeKind::DIRECTIVE_COORDINATE;

    public NameNode $name;
}
