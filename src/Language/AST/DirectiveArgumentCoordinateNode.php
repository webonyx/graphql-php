<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

/**
 * `@directive(argument:)`.
 */
class DirectiveArgumentCoordinateNode extends Node implements SchemaCoordinateNode
{
    public string $kind = NodeKind::DIRECTIVE_ARGUMENT_COORDINATE;

    public NameNode $name;

    public NameNode $argumentName;
}
