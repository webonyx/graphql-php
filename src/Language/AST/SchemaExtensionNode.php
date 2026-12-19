<?php declare(strict_types=1);

namespace GraphQL\Language\AST;

class SchemaExtensionNode extends Node implements TypeSystemExtensionNode
{
    public string $kind = NodeKind::SCHEMA_EXTENSION;

    /** @var NodeList<DirectiveNode> */
    public NodeList $directives;

    /** @var NodeList<OperationTypeDefinitionNode> */
    public NodeList $operationTypes;

    public function __construct(array $vars)
    {
        parent::__construct($vars);
        $this->directives ??= new NodeList([]);
        $this->operationTypes ??= new NodeList([]);
    }
}
