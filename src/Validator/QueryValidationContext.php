<?php declare(strict_types=1);

namespace GraphQL\Validator;

use GraphQL\Error\Error;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\HasSelectionSet;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\VariableNode;
use GraphQL\Language\Visitor;
use GraphQL\Type\Definition\Argument;
use GraphQL\Type\Definition\CompositeType;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\FieldDefinition;
use GraphQL\Type\Definition\InputType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\TypeInfo;

/**
 * An instance of this class is passed as the "this" context to all validators,
 * allowing access to commonly useful contextual information from within a
 * validation rule.
 *
 * @phpstan-type VariableUsage array{node: VariableNode, type: (Type&InputType)|null, defaultValue: mixed}
 */
class QueryValidationContext implements ValidationContext
{
    protected Schema $schema;

    protected DocumentNode $ast;

    /** @var list<Error> */
    protected array $errors = [];

    private TypeInfo $typeInfo;

    private int $maxErrors;

    private bool $aborted = false;

    /** @var array<string, FragmentDefinitionNode> */
    private array $fragments;

    /** @var \SplObjectStorage<HasSelectionSet, array<int, FragmentSpreadNode>> */
    private \SplObjectStorage $fragmentSpreads;

    /** @var \SplObjectStorage<OperationDefinitionNode, array<int, FragmentDefinitionNode>> */
    private \SplObjectStorage $recursivelyReferencedFragments;

    /** @var \SplObjectStorage<HasSelectionSet, array<int, VariableUsage>> */
    private \SplObjectStorage $variableUsages;

    /** @var \SplObjectStorage<HasSelectionSet, array<int, VariableUsage>> */
    private \SplObjectStorage $recursiveVariableUsages;

    public function __construct(Schema $schema, DocumentNode $ast, TypeInfo $typeInfo, int $maxErrors)
    {
        $this->schema = $schema;
        $this->ast = $ast;
        $this->typeInfo = $typeInfo;
        $this->maxErrors = $maxErrors;

        $this->fragmentSpreads = new \SplObjectStorage();
        $this->recursivelyReferencedFragments = new \SplObjectStorage();
        $this->variableUsages = new \SplObjectStorage();
        $this->recursiveVariableUsages = new \SplObjectStorage();
    }

    /** @throws ValidationAborted */
    public function reportError(Error $error): void
    {
        if (count($this->errors) >= $this->maxErrors) {
            if (! $this->aborted) {
                $this->errors[] = new Error('Too many validation errors, error limit reached. Validation aborted.');
                $this->aborted = true;
            }

            throw new ValidationAborted();
        }

        $this->errors[] = $error;
    }

    /** @return list<Error> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getDocument(): DocumentNode
    {
        return $this->ast;
    }

    public function getSchema(): Schema
    {
        return $this->schema;
    }

    /**
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    public function getRecursiveVariableUsages(OperationDefinitionNode $operation): array
    {
        return $this->recursiveVariableUsages[$operation] ??= $this->computeRecursiveVariableUsages($operation);
    }

    /**
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    protected function computeRecursiveVariableUsages(OperationDefinitionNode $operation): array
    {
        $allUsages = [$this->getVariableUsages($operation)];
        foreach ($this->getRecursivelyReferencedFragments($operation) as $fragment) {
            $allUsages[] = $this->getVariableUsages($fragment);
        }

        return array_merge(...$allUsages);
    }

    /**
     * @param HasSelectionSet&Node $node
     *
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    private function getVariableUsages(HasSelectionSet $node): array
    {
        return $this->variableUsages[$node] ??= $this->computeVariableUsages($node);
    }

    /**
     * @param HasSelectionSet&Node $node
     *
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    protected function computeVariableUsages(HasSelectionSet $node): array
    {
        $usages = [];
        $typeInfo = new TypeInfo($this->schema);
        Visitor::visit(
            $node,
            Visitor::visitWithTypeInfo(
                $typeInfo,
                [
                    NodeKind::VARIABLE_DEFINITION => static fn () => Visitor::skipNode(),
                    NodeKind::VARIABLE => static function (VariableNode $variable) use (&$usages, $typeInfo): void {
                        $usages[] = [
                            'node' => $variable,
                            'type' => $typeInfo->getInputType(),
                            'defaultValue' => $typeInfo->getDefaultValue(),
                        ];
                    },
                ]
            )
        );

        return $usages;
    }

    /** @return array<int, FragmentDefinitionNode> */
    public function getRecursivelyReferencedFragments(OperationDefinitionNode $operation): array
    {
        return $this->recursivelyReferencedFragments[$operation] ??= $this->computeRecursivelyReferencedFragments($operation);
    }

    /** @return array<int, FragmentDefinitionNode> */
    protected function computeRecursivelyReferencedFragments(OperationDefinitionNode $operation): array
    {
        $fragments = [];
        $collectedNames = [];
        $nodesToVisit = [$operation];
        while ($nodesToVisit !== []) {
            $node = array_pop($nodesToVisit);
            $spreads = $this->getFragmentSpreads($node);
            foreach ($spreads as $spread) {
                $fragName = $spread->name->value;

                if ($collectedNames[$fragName] ?? false) {
                    continue;
                }

                $collectedNames[$fragName] = true;
                $fragment = $this->getFragment($fragName);
                if ($fragment === null) {
                    continue;
                }

                $fragments[] = $fragment;
                $nodesToVisit[] = $fragment;
            }
        }

        return $fragments;
    }

    /**
     * @param OperationDefinitionNode|FragmentDefinitionNode $node
     *
     * @return array<int, FragmentSpreadNode>
     */
    public function getFragmentSpreads(HasSelectionSet $node): array
    {
        return $this->fragmentSpreads[$node] ??= $this->computeFragmentSpreads($node);
    }

    /**
     * @param OperationDefinitionNode|FragmentDefinitionNode $node
     *
     * @return array<int, FragmentSpreadNode>
     */
    protected function computeFragmentSpreads(HasSelectionSet $node): array
    {
        $spreads = [];

        $setsToVisit = [$node->getSelectionSet()];
        while ($setsToVisit !== []) {
            $set = array_pop($setsToVisit);

            foreach ($set->selections as $selection) {
                if ($selection instanceof FragmentSpreadNode) {
                    $spreads[] = $selection;
                } else {
                    assert($selection instanceof FieldNode || $selection instanceof InlineFragmentNode);

                    $selectionSet = $selection->selectionSet;
                    if ($selectionSet !== null) {
                        $setsToVisit[] = $selectionSet;
                    }
                }
            }
        }

        return $spreads;
    }

    public function getFragment(string $name): ?FragmentDefinitionNode
    {
        if (! isset($this->fragments)) {
            $fragments = [];
            foreach ($this->getDocument()->definitions as $statement) {
                if ($statement instanceof FragmentDefinitionNode) {
                    $fragments[$statement->name->value] = $statement;
                }
            }

            $this->fragments = $fragments;
        }

        return $this->fragments[$name] ?? null;
    }

    public function getType(): ?Type
    {
        return $this->typeInfo->getType();
    }

    /** @return (CompositeType&Type)|null */
    public function getParentType(): ?CompositeType
    {
        return $this->typeInfo->getParentType();
    }

    /** @return (Type&InputType)|null */
    public function getInputType(): ?InputType
    {
        return $this->typeInfo->getInputType();
    }

    /** @return (Type&InputType)|null */
    public function getParentInputType(): ?InputType
    {
        return $this->typeInfo->getParentInputType();
    }

    public function getFieldDef(): ?FieldDefinition
    {
        return $this->typeInfo->getFieldDef();
    }

    public function getDirective(): ?Directive
    {
        return $this->typeInfo->getDirective();
    }

    public function getArgument(): ?Argument
    {
        return $this->typeInfo->getArgument();
    }
}
