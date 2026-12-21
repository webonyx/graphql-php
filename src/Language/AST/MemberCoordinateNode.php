<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

/**
 * `Type.member`, a field, an input field or an enum value.
 */
class MemberCoordinateNode extends Node implements SchemaCoordinateNode
{
    public string $kind = NodeKind::MEMBER_COORDINATE;

    public NameNode $name;

    public NameNode $memberName;
}
