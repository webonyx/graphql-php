<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

class ObjectTypeDefinitionNode extends Node implements TypeDefinitionNode
{
    public string $kind = NodeKind::OBJECT_TYPE_DEFINITION;

    public NameNode $name;

    /** @var NodeList<NamedTypeNode> */
    public NodeList $interfaces;

    /** @var NodeList<DirectiveNode> */
    public NodeList $directives;

    /** @var NodeList<FieldDefinitionNode> */
    public NodeList $fields;

    public ?StringValueNode $description = null;

    public function __construct(array $vars)
    {
        parent::__construct($vars);
        $this->interfaces ??= new NodeList([]);
        $this->directives ??= new NodeList([]);
        $this->fields ??= new NodeList([]);
    }

    public function getName(): NameNode
    {
        return $this->name;
    }
}
