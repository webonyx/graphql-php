<?php declare(strict_types=1);

namespace GraphQL\Type\Definition;

use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\ValueNode;

/**
 * Placeholder for the default value of an input field until all fields of its type are defined.
 *
 * @internal
 */
class UnresolvedDefaultValue
{
    /** @var ValueNode&Node */
    public ValueNode $valueNode;

    /** @param ValueNode&Node $valueNode */
    public function __construct(ValueNode $valueNode)
    {
        $this->valueNode = $valueNode;
    }
}
