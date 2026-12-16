<?php declare(strict_types=1);

namespace GraphQL\Validator\Rules;

use GraphQL\Error\Error;
use GraphQL\Language\AST\DirectiveNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Language\Visitor;
use GraphQL\Language\VisitorOperation;
use GraphQL\Type\Definition\AbstractType;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Schema;
use GraphQL\Validator\QueryValidationContext;

class SingleFieldSubscription extends ValidationRule
{
    public function getVisitor(QueryValidationContext $context): array
    {
        return [
            NodeKind::OPERATION_DEFINITION => static function (OperationDefinitionNode $node) use ($context): VisitorOperation {
                if ($node->operation === 'subscription') {
                    $schema = $context->getSchema();
                    $subscriptionType = $schema->getSubscriptionType();

                    if ($subscriptionType !== null) {
                        $operationName = $node->name->value ?? null;

                        // Collect fields by expanding fragments, also collecting forbidden directives
                        /** @var array<string, array<int, FieldNode>> $groupedFieldSet */
                        $groupedFieldSet = [];
                        /** @var array<string, true> $visitedFragments */
                        $visitedFragments = [];
                        /** @var array<int, DirectiveNode> $forbiddenDirectiveNodes */
                        $forbiddenDirectiveNodes = [];
                        self::collectFields(
                            $context,
                            $subscriptionType,
                            $node->selectionSet,
                            $groupedFieldSet,
                            $visitedFragments,
                            $forbiddenDirectiveNodes
                        );

                        if ($forbiddenDirectiveNodes !== []) {
                            $context->reportError(new Error(
                                static::skipIncludeInOperation($operationName),
                                $forbiddenDirectiveNodes
                            ));

                            return Visitor::skipNode();
                        }

                        if (count($groupedFieldSet) > 1) {
                            $keys = array_keys($groupedFieldSet);
                            /** @var array<int, FieldNode> $extraFieldNodes */
                            $extraFieldNodes = [];
                            for ($keyIndex = 1, $keyCount = count($keys); $keyIndex < $keyCount; ++$keyIndex) {
                                foreach ($groupedFieldSet[$keys[$keyIndex]] as $fieldNode) {
                                    $extraFieldNodes[] = $fieldNode;
                                }
                            }

                            $context->reportError(new Error(
                                static::multipleFieldsInOperation($operationName),
                                $extraFieldNodes
                            ));
                        }

                        // Check for introspection fields
                        foreach ($groupedFieldSet as $fieldNodes) {
                            $fieldName = $fieldNodes[0]->name->value;
                            if ($fieldName[0] === '_' && ($fieldName[1] ?? '') === '_') {
                                $context->reportError(new Error(
                                    static::introspectionFieldInOperation($operationName),
                                    $fieldNodes
                                ));
                            }
                        }
                    }
                }

                return Visitor::skipNode();
            },
        ];
    }

    /**
     * @param array<string, array<int, FieldNode>> $groupedFieldSet
     * @param array<string, true> $visitedFragments
     * @param array<int, DirectiveNode> $forbiddenDirectiveNodes
     *
     * @throws \Exception
     */
    protected static function collectFields(
        QueryValidationContext $context,
        ObjectType $runtimeType,
        SelectionSetNode $selectionSet,
        array &$groupedFieldSet,
        array &$visitedFragments,
        array &$forbiddenDirectiveNodes
    ): void {
        $schema = $context->getSchema();
        $context->spendFragmentWork(count($selectionSet->selections));
        foreach ($selectionSet->selections as $selection) {
            if ($selection instanceof FieldNode) {
                $context->spendFragmentWork(count($selection->directives));
                foreach ($selection->directives as $directive) {
                    $directiveName = $directive->name->value;
                    if ($directiveName === Directive::SKIP_NAME || $directiveName === Directive::INCLUDE_NAME) {
                        $forbiddenDirectiveNodes[] = $directive;
                    }
                }

                $responseKey = $selection->alias->value ?? $selection->name->value;
                if (! isset($groupedFieldSet[$responseKey])) {
                    $groupedFieldSet[$responseKey] = [];
                }

                $groupedFieldSet[$responseKey][] = $selection;
            } elseif ($selection instanceof InlineFragmentNode) {
                if (! self::doesFragmentConditionMatch($schema, $selection, $runtimeType)) {
                    continue;
                }

                self::collectFields(
                    $context,
                    $runtimeType,
                    $selection->selectionSet,
                    $groupedFieldSet,
                    $visitedFragments,
                    $forbiddenDirectiveNodes
                );
            } elseif ($selection instanceof FragmentSpreadNode) {
                $fragmentName = $selection->name->value;
                if (isset($visitedFragments[$fragmentName])) {
                    continue;
                }

                $visitedFragments[$fragmentName] = true;

                $fragment = $context->getFragment($fragmentName);
                if ($fragment === null) {
                    continue;
                }

                if (! self::doesFragmentConditionMatch($schema, $fragment, $runtimeType)) {
                    continue;
                }

                self::collectFields(
                    $context,
                    $runtimeType,
                    $fragment->selectionSet,
                    $groupedFieldSet,
                    $visitedFragments,
                    $forbiddenDirectiveNodes
                );
            }
        }
    }

    /**
     * @param InlineFragmentNode|FragmentDefinitionNode $fragment
     *
     * @throws \Exception
     */
    protected static function doesFragmentConditionMatch(Schema $schema, Node $fragment, ObjectType $type): bool
    {
        $typeConditionNode = $fragment->typeCondition;
        if ($typeConditionNode === null) {
            return true;
        }

        $conditionalType = $schema->getType($typeConditionNode->name->value);
        if ($conditionalType === $type) {
            return true;
        }

        if ($conditionalType instanceof AbstractType) {
            return $schema->isSubType($conditionalType, $type);
        }

        return false;
    }

    public static function multipleFieldsInOperation(?string $operationName): string
    {
        if ($operationName === null) {
            return 'Anonymous Subscription must select only one top level field.';
        }

        return "Subscription \"{$operationName}\" must select only one top level field.";
    }

    public static function introspectionFieldInOperation(?string $operationName): string
    {
        if ($operationName === null) {
            return 'Anonymous Subscription must not select an introspection top level field.';
        }

        return "Subscription \"{$operationName}\" must not select an introspection top level field.";
    }

    public static function skipIncludeInOperation(?string $operationName): string
    {
        if ($operationName === null) {
            return 'Anonymous Subscription must not use `@skip` or `@include` directives in the top level selection.';
        }

        return "Subscription \"{$operationName}\" must not use `@skip` or `@include` directives in the top level selection.";
    }
}
