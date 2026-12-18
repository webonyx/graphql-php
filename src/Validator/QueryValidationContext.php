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
use GraphQL\Language\Parser;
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
 * An instance of this class is passed as the "this" context to all validators.
 * It allows access to commonly useful contextual information from within a validation rule.
 *
 * @phpstan-type VariableUsage array{node: VariableNode, type: (Type&InputType)|null, defaultValue: mixed}
 *
 * @phpstan-import-type ValidationOptions from DocumentValidator
 */
class QueryValidationContext implements ValidationContext
{
    protected Schema $schema;

    protected DocumentNode $ast;

    /** @var list<Error> */
    protected array $errors = [];

    protected TypeInfo $typeInfo;

    protected int $maxErrors;

    protected bool $hideSuggestions;

    protected bool $aborted = false;

    protected int $remainingFragmentWork;

    protected int $remainingFieldComparisonWork;

    protected int $remainingFieldConflicts;

    protected int $fieldComparisonDepth = 0;

    /** @var array<string, FragmentDefinitionNode> */
    protected array $fragments;

    /** @var \SplObjectStorage<HasSelectionSet, array<int, FragmentSpreadNode>> */
    protected \SplObjectStorage $fragmentSpreads;

    /** @var array<string, array<int, FragmentDefinitionNode>> */
    protected array $recursivelyReferencedFragments = [];

    /** @var array<string, array<int, VariableUsage>> */
    protected array $recursiveFragmentVariableUsages = [];

    /** @var \SplObjectStorage<HasSelectionSet, array<int, VariableUsage>> */
    protected \SplObjectStorage $variableUsages;

    /** @var \SplObjectStorage<HasSelectionSet, array<int, VariableUsage>> */
    protected \SplObjectStorage $recursiveVariableUsages;

    /** @param ValidationOptions $options */
    public function __construct(
        Schema $schema,
        DocumentNode $ast,
        TypeInfo $typeInfo,
        array $options = []
    ) {
        $this->schema = $schema;
        $this->ast = $ast;
        $this->typeInfo = $typeInfo;
        $this->maxErrors = $options['maxErrors'] ?? DocumentValidator::DEFAULT_MAX_ERRORS;
        $this->hideSuggestions = $options['hideSuggestions'] ?? DocumentValidator::DEFAULT_HIDE_SUGGESTIONS;
        $this->remainingFragmentWork = $options['maxFragmentWork'] ?? DocumentValidator::DEFAULT_MAX_FRAGMENT_WORK;
        $this->remainingFieldComparisonWork = $options['maxFieldComparisonWork'] ?? DocumentValidator::DEFAULT_MAX_FIELD_COMPARISON_WORK;
        $this->remainingFieldConflicts = $options['maxFieldConflicts'] ?? DocumentValidator::DEFAULT_MAX_FIELD_CONFLICTS;

        $this->fragmentSpreads = new \SplObjectStorage();
        $this->variableUsages = new \SplObjectStorage();
        $this->recursiveVariableUsages = new \SplObjectStorage();
    }

    /** Whether errors omit their "Did you mean ...?" suggestions. */
    public function hideSuggestions(): bool
    {
        return $this->hideSuggestions;
    }

    /** @throws ValidationAborted */
    public function reportError(Error $error): void
    {
        if ($this->aborted) {
            throw new ValidationAborted();
        }

        if (count($this->errors) >= $this->maxErrors) {
            $this->errors[] = new Error('Too many validation errors, error limit reached. Validation aborted.');
            $this->aborted = true;

            throw new ValidationAborted();
        }

        $this->errors[] = $error;
    }

    /**
     * Aborts validation once the fragment work of all rules exceeds the maxFragmentWork validation option.
     *
     * @throws ValidationAborted
     */
    public function spendFragmentWork(int $cost): void
    {
        if (! $this->aborted && $cost <= $this->remainingFragmentWork) {
            $this->remainingFragmentWork -= $cost;

            return;
        }

        $this->abort(new Error('Fragment work limit reached. Validation aborted.'));
    }

    /**
     * Aborts validation once comparing fields for OverlappingFieldsCanBeMerged exceeds the maxFieldComparisonWork validation option.
     *
     * @throws ValidationAborted
     */
    public function spendFieldComparisonWork(int $cost): void
    {
        if (! $this->aborted && $cost <= $this->remainingFieldComparisonWork) {
            $this->remainingFieldComparisonWork -= $cost;

            return;
        }

        $this->abort(new Error('Field comparison work limit reached. Validation aborted.'));
    }

    /**
     * Aborts validation once OverlappingFieldsCanBeMerged finds more conflicts than the maxFieldConflicts validation option.
     *
     * @param array<Node> $nodes
     *
     * @throws ValidationAborted
     */
    public function countFieldConflict(array $nodes): void
    {
        if (! $this->aborted && $this->remainingFieldConflicts > 0) {
            --$this->remainingFieldConflicts;

            return;
        }

        $this->abort(new Error('Field conflict limit reached. Validation aborted.', $nodes));
    }

    /**
     * Aborts validation once OverlappingFieldsCanBeMerged nests comparisons deeper than the parser recursion limit, before the call stack overflows.
     *
     * @throws ValidationAborted
     */
    public function enterFieldComparison(): void
    {
        if (
            ! $this->aborted
            && $this->fieldComparisonDepth < Parser::DEFAULT_RECURSION_LIMIT
        ) {
            ++$this->fieldComparisonDepth;

            return;
        }

        $this->abort(new Error('Field comparison depth limit reached. Validation aborted.'));
    }

    public function leaveFieldComparison(): void
    {
        --$this->fieldComparisonDepth;
    }

    /** @throws ValidationAborted */
    protected function abort(Error $error): void
    {
        if (! $this->aborted) {
            $this->errors[] = $error;
            $this->aborted = true;
        }

        throw new ValidationAborted();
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
        $fragmentNamesKey = $this->fragmentNamesKey([$operation]);
        $fragmentUsages = $this->recursiveFragmentVariableUsages[$fragmentNamesKey] ??= $this->computeFragmentVariableUsages($operation);
        $this->spendFragmentWork(count($fragmentUsages));

        return array_merge($this->getVariableUsages($operation), $fragmentUsages);
    }

    /**
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    protected function computeFragmentVariableUsages(OperationDefinitionNode $operation): array
    {
        $fragments = $this->getRecursivelyReferencedFragments($operation);

        $allUsages = [];
        foreach ($fragments as $fragment) {
            $usages = $this->getVariableUsages($fragment);
            $this->spendFragmentWork(count($usages));
            $allUsages[] = $usages;
        }

        return array_merge([], ...$allUsages);
    }

    /**
     * @param HasSelectionSet&Node $node
     *
     * @throws \Exception
     *
     * @phpstan-return array<int, VariableUsage>
     */
    protected function getVariableUsages(HasSelectionSet $node): array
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

    /**
     * @throws ValidationAborted
     *
     * @return array<int, FragmentDefinitionNode>
     */
    public function getRecursivelyReferencedFragments(OperationDefinitionNode $operation): array
    {
        $fragmentNamesKey = $this->fragmentNamesKey([$operation]);
        $fragments = $this->recursivelyReferencedFragments[$fragmentNamesKey] ??= $this->computeRecursivelyReferencedFragments($operation);
        $this->spendFragmentWork(count($fragments));

        return $fragments;
    }

    /**
     * @param array<int, OperationDefinitionNode> $operations
     *
     * @throws ValidationAborted
     *
     * @return array<int, FragmentDefinitionNode>
     */
    public function getRecursivelyReferencedFragmentsForOperations(array $operations): array
    {
        $fragmentNamesKey = $this->fragmentNamesKey($operations);
        $fragments = $this->recursivelyReferencedFragments[$fragmentNamesKey] ??= $this->computeRecursivelyReferencedFragmentsForOperations($operations);
        $this->spendFragmentWork(count($fragments));

        return $fragments;
    }

    /**
     * @throws ValidationAborted
     *
     * @return array<int, FragmentDefinitionNode>
     */
    protected function computeRecursivelyReferencedFragments(OperationDefinitionNode $operation): array
    {
        return $this->computeRecursivelyReferencedFragmentsForOperations([$operation]);
    }

    /**
     * @param array<int, OperationDefinitionNode> $operations
     *
     * @throws ValidationAborted
     *
     * @return array<int, FragmentDefinitionNode>
     */
    protected function computeRecursivelyReferencedFragmentsForOperations(array $operations): array
    {
        $collectedNames = $this->spreadFragmentNames($operations);
        $this->spendFragmentWork(count($collectedNames));

        $fragments = [];
        $namesToVisit = array_keys($collectedNames);
        for ($nameIndex = 0; $nameIndex < count($namesToVisit); ++$nameIndex) {
            $fragment = $this->getFragment($namesToVisit[$nameIndex]);
            if ($fragment === null) {
                continue;
            }

            $fragments[] = $fragment;
            $spreads = $this->getFragmentSpreads($fragment);
            $this->spendFragmentWork(count($spreads));
            foreach ($spreads as $spread) {
                $fragmentName = $spread->name->value;
                if (! isset($collectedNames[$fragmentName])) {
                    $collectedNames[$fragmentName] = true;
                    $namesToVisit[] = $fragmentName;
                }
            }
        }

        return $fragments;
    }

    /** @param array<int, OperationDefinitionNode> $operations */
    protected function fragmentNamesKey(array $operations): string
    {
        $fragmentNames = $this->spreadFragmentNames($operations);
        ksort($fragmentNames);

        return implode(',', array_keys($fragmentNames));
    }

    /**
     * @param array<int, OperationDefinitionNode> $operations
     *
     * @return array<string, true>
     */
    protected function spreadFragmentNames(array $operations): array
    {
        $fragmentNames = [];
        foreach ($operations as $operation) {
            foreach ($this->getFragmentSpreads($operation) as $spread) {
                $fragmentNames[$spread->name->value] = true;
            }
        }

        return $fragmentNames;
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
