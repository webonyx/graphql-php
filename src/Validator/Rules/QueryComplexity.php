<?php declare(strict_types=1);

namespace GraphQL\Validator\Rules;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Values;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Language\AST\VariableDefinitionNode;
use GraphQL\Language\Visitor;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\FieldDefinition;
use GraphQL\Type\Introspection;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\ValidationAborted;

/**
 * @deprecated use the maxQueryComplexity execution option or Complexity::calculate(), which analyze only the operation to execute
 */
class QueryComplexity extends QuerySecurityRule
{
    protected int $maxQueryComplexity;

    protected int $queryComplexity;

    /** @var array<string, mixed> */
    protected array $rawVariableValues = [];

    protected int $maxCoercionErrors = Values::DEFAULT_MAX_ERRORS;

    protected bool $requireObjectInputs = false;

    /** @var NodeList<VariableDefinitionNode> */
    protected NodeList $variableDefs;

    protected QueryValidationContext $context;

    /** @var \SplObjectStorage<FieldNode, FieldDefinition|null> */
    protected \SplObjectStorage $fieldDefinitions;

    /** @var array<string, mixed>|null Lazily coerced variable values; reset per operation. */
    protected ?array $coercedVariableValues = null;

    /**
     * Did variable coercion fail for this document?
     *
     * The errors have been reported to the context, so complexity analysis is abandoned.
     */
    protected bool $variableCoercionFailed = false;

    /** @var array<string, int> */
    protected array $fragmentComplexities = [];

    protected int $fragmentDepth = 0;

    /** @throws \InvalidArgumentException */
    public function __construct(int $maxQueryComplexity)
    {
        $this->setMaxQueryComplexity($maxQueryComplexity);
    }

    public function getVisitor(QueryValidationContext $context): array
    {
        $this->queryComplexity = 0;
        $this->context = $context;
        $this->variableDefs = new NodeList([]);
        $this->fieldDefinitions = new \SplObjectStorage();
        $this->coercedVariableValues = null;
        $this->variableCoercionFailed = false;
        $this->fragmentComplexities = [];

        return $this->invokeIfNeeded(
            $context,
            [
                NodeKind::FIELD => function (FieldNode $field) use ($context): void {
                    $this->fieldDefinitions[$field] = $context->getFieldDef();
                },
                NodeKind::DOCUMENT => [
                    'leave' => function (DocumentNode $document) use ($context): void {
                        $errors = $context->getErrors();

                        if ($errors !== []) {
                            return;
                        }

                        if ($this->maxQueryComplexity === self::DISABLED) {
                            return;
                        }

                        foreach ($this->analyzedOperations($document) as $operation) {
                            $this->variableDefs = $operation->variableDefinitions;
                            $this->coercedVariableValues = null;
                            $this->fragmentComplexities = [];
                            $this->queryComplexity = $this->fieldComplexity($operation->selectionSet);

                            // Without usable variable values the computed complexity is meaningless: it is a partial sum of whatever was visited before coercion failed.
                            // Reset it so `getQueryComplexity()` does not expose it.
                            // The coercion errors were reported.
                            if ($this->variableCoercionFailed) {
                                $this->queryComplexity = 0;

                                return;
                            }

                            if ($this->queryComplexity > $this->maxQueryComplexity) {
                                $context->reportError(
                                    new Error(static::maxQueryComplexityErrorMessage(
                                        $this->maxQueryComplexity,
                                        $this->queryComplexity
                                    ))
                                );

                                return;
                            }
                        }
                    },
                ],
            ]
        );
    }

    /** @return iterable<OperationDefinitionNode> */
    protected function analyzedOperations(DocumentNode $document): iterable
    {
        foreach ($document->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                yield $definition;
            }
        }
    }

    /** @throws \Exception */
    protected function fieldComplexity(SelectionSetNode $selectionSet): int
    {
        $this->spendFragmentWorkInsideFragment(count($selectionSet->selections));

        $complexity = 0;
        foreach ($selectionSet->selections as $selection) {
            if ($this->variableCoercionFailed) {
                return 0;
            }

            $complexity = self::saturatingAdd($complexity, $this->nodeComplexity($selection));
        }

        return $complexity;
    }

    /** @throws \Exception */
    protected function nodeComplexity(SelectionNode $node): int
    {
        switch (true) {
            case $node instanceof FieldNode:
                // Exclude __schema field and all nested content from complexity calculation
                if ($node->name->value === Introspection::SCHEMA_FIELD_NAME) {
                    return 0;
                }

                $this->spendFragmentWorkInsideFragment(count($node->directives) + self::argumentValueNodeCount($node));

                if ($this->directiveExcludesField($node)) {
                    return 0;
                }

                $childrenComplexity = isset($node->selectionSet)
                    ? $this->fieldComplexity($node->selectionSet)
                    : 0;

                $fieldDef = $this->fieldDefinition($node);
                if ($fieldDef instanceof FieldDefinition && $fieldDef->complexityFn !== null) {
                    $fieldArguments = $this->buildFieldArguments($node);

                    if ($this->variableCoercionFailed) {
                        return 0;
                    }

                    // Over the limit already, so skip a complexity function that could overflow or undercount
                    if ($childrenComplexity > $this->maxQueryComplexity) {
                        return $childrenComplexity;
                    }

                    $complexity = ($fieldDef->complexityFn)($childrenComplexity, $fieldArguments);

                    return max(0, $complexity);
                }

                return self::saturatingAdd($childrenComplexity, 1);

            case $node instanceof InlineFragmentNode:
                return $this->fieldComplexity($node->selectionSet);

            case $node instanceof FragmentSpreadNode:
                $fragment = $this->getFragment($node);

                if ($fragment !== null) {
                    return $this->fragmentComplexities[$fragment->name->value]
                        ??= $this->fragmentComplexity($fragment);
                }
        }

        return 0;
    }

    /** @throws \Exception */
    protected function fragmentComplexity(FragmentDefinitionNode $fragment): int
    {
        ++$this->fragmentDepth;
        try {
            return $this->fieldComplexity($fragment->selectionSet);
        } finally {
            --$this->fragmentDepth;
        }
    }

    /**
     * Counts every value node, so a list literal costs its length.
     *
     * @throws \Exception
     */
    protected static function argumentValueNodeCount(FieldNode $node): int
    {
        $count = 0;
        foreach ($node->arguments as $argument) {
            Visitor::visit($argument->value, [
                'enter' => static function () use (&$count): void {
                    ++$count;
                },
            ]);
        }

        return $count;
    }

    /** @throws ValidationAborted */
    protected function spendFragmentWorkInsideFragment(int $cost): void
    {
        if ($this->fragmentDepth > 0) {
            $this->context->spendFragmentWork($cost);
        }
    }

    protected static function saturatingAdd(int $augend, int $addend): int
    {
        return $augend > PHP_INT_MAX - $addend
            ? PHP_INT_MAX
            : $augend + $addend;
    }

    protected function fieldDefinition(FieldNode $field): ?FieldDefinition
    {
        return $this->fieldDefinitions[$field] ?? null;
    }

    /**
     * Will the given field be executed at all, given the directives placed upon it?
     *
     * @throws \Exception
     * @throws \ReflectionException
     * @throws InvariantViolation
     */
    protected function directiveExcludesField(FieldNode $node): bool
    {
        foreach ($node->directives as $directiveNode) {
            if ($directiveNode->name->value === Directive::INCLUDE_NAME) {
                $variableValues = $this->getCoercedVariableValues();
                if ($variableValues === null) {
                    return false;
                }

                $includeArguments = Values::getArgumentValues(
                    Directive::includeDirective(),
                    $directiveNode,
                    $variableValues
                );
                assert(is_bool($includeArguments['if']), 'ensured by query validation');

                if (! $includeArguments['if']) {
                    return true;
                }
            }

            if ($directiveNode->name->value === Directive::SKIP_NAME) {
                $variableValues = $this->getCoercedVariableValues();
                if ($variableValues === null) {
                    return false;
                }

                $skipArguments = Values::getArgumentValues(
                    Directive::skipDirective(),
                    $directiveNode,
                    $variableValues
                );
                assert(is_bool($skipArguments['if']), 'ensured by query validation');

                if ($skipArguments['if']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Coerce variable values once per operation and cache them.
     *
     * Returns `null` when coercion failed, in which case the coercion errors have been reported to the validation context.
     *
     * @throws \Exception
     * @throws InvariantViolation
     *
     * @return array<string, mixed>|null
     */
    protected function getCoercedVariableValues(): ?array
    {
        if ($this->variableCoercionFailed) {
            return null;
        }

        if ($this->coercedVariableValues !== null) {
            return $this->coercedVariableValues;
        }

        [$errors, $variableValues] = Values::getVariableValues(
            $this->context->getSchema(),
            $this->variableDefs,
            $this->getRawVariableValues(),
            $this->maxCoercionErrors,
            $this->requireObjectInputs
        );
        if ($errors !== null && $errors !== []) {
            $this->variableCoercionFailed = true;

            foreach ($errors as $error) {
                $this->context->reportError($error);
            }

            return null;
        }

        return $this->coercedVariableValues = $variableValues ?? [];
    }

    /** @return array<string, mixed> */
    public function getRawVariableValues(): array
    {
        return $this->rawVariableValues;
    }

    /** @param array<string, mixed>|null $rawVariableValues */
    public function setRawVariableValues(?array $rawVariableValues = null): void
    {
        $this->rawVariableValues = $rawVariableValues ?? [];
    }

    public function setMaxCoercionErrors(int $maxCoercionErrors): void
    {
        $this->maxCoercionErrors = $maxCoercionErrors;
    }

    public function setRequireObjectInputs(bool $requireObjectInputs): void
    {
        $this->requireObjectInputs = $requireObjectInputs;
    }

    /**
     * @throws \Exception
     * @throws InvariantViolation
     *
     * @return array<string, mixed>
     */
    protected function buildFieldArguments(FieldNode $node): array
    {
        $fieldDef = $this->fieldDefinition($node);

        /** @var array<string, mixed> $args */
        $args = [];

        if ($fieldDef instanceof FieldDefinition) {
            $variableValues = $this->getCoercedVariableValues();
            if ($variableValues === null) {
                return $args;
            }

            $args = Values::getArgumentValues($fieldDef, $node, $variableValues);
        }

        return $args;
    }

    public function getMaxQueryComplexity(): int
    {
        return $this->maxQueryComplexity;
    }

    /**
     * Complexity of the first analyzed operation exceeding the defined limit.
     * In case no operation exceeds the limit, complexity of the last analyzed operation.
     */
    public function getQueryComplexity(): int
    {
        return $this->queryComplexity;
    }

    public function setQueryComplexity(int $queryComplexity): void
    {
        $this->queryComplexity = $queryComplexity;
    }

    /**
     * Set max query complexity.
     * If equal to 0 no check is done.
     * Must be greater or equal to 0.
     *
     * @throws \InvalidArgumentException
     */
    public function setMaxQueryComplexity(int $maxQueryComplexity): void
    {
        $this->checkIfGreaterOrEqualToZero('maxQueryComplexity', $maxQueryComplexity);

        $this->maxQueryComplexity = $maxQueryComplexity;
    }

    public static function maxQueryComplexityErrorMessage(int $max, int $count): string
    {
        return "Max query complexity should be {$max} but got {$count}.";
    }

    protected function isEnabled(): bool
    {
        return $this->maxQueryComplexity !== self::DISABLED;
    }
}
