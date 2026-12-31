<?php declare(strict_types=1);

namespace GraphQL\Validator\Rules;

use GraphQL\Error\Error;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Validator\QueryValidationContext;

/**
 * @see https://spec.graphql.org/September2025/#sec-Operation-Type-Existence
 */
class KnownOperationTypes extends ValidationRule
{
    public function getVisitor(QueryValidationContext $context): array
    {
        return [
            NodeKind::OPERATION_DEFINITION => static function (OperationDefinitionNode $node) use ($context): void {
                if ($context->getType() === null) {
                    $context->reportError(new Error(
                        "The {$node->operation} operation is not supported by the schema.",
                        [$node]
                    ));
                }
            },
        ];
    }
}
