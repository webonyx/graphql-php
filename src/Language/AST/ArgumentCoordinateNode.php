<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

/**
 * `Type.field(argument:)`.
 */
class ArgumentCoordinateNode extends Node implements SchemaCoordinateNode
{
    public string $kind = NodeKind::ARGUMENT_COORDINATE;

    public NameNode $name;

    public NameNode $fieldName;

    public NameNode $argumentName;
}
