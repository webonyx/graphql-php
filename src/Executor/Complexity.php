<?php declare(strict_types=1);

namespace GraphQL\Executor;

use GraphQL\Error\Error;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryComplexity;

/**
 * Calculates the complexity of the operation that execution selects.
 *
 * @phpstan-import-type ExecutionOptions from Executor
 *
 * @see \GraphQL\Tests\Executor\ComplexityTest
 */
class Complexity
{
    /**
     * Returns the errors of coercing the variables the complexity depends on, and the complexity of the operation to execute.
     *
     * Expects a document that passed validation.
     * Returns the complexity 0 when execution would select no operation, since execution then reports that error.
     * With a maxQueryComplexity other than 0, the errors include the complexity error once the complexity exceeds it, and complexity functions are skipped once their children exceed it.
     *
     * @param array<string, mixed>|null $variableValues
     *
     * @phpstan-param ExecutionOptions $options
     *
     * @throws \Exception
     *
     * @return array{list<Error>, int}
     *
     * @api
     */
    public static function calculate(
        Schema $schema,
        DocumentNode $document,
        ?array $variableValues = null,
        ?string $operationName = null,
        array $options = []
    ): array {
        $maxQueryComplexity = $options['maxQueryComplexity'] ?? 0;
        $maxCoercionErrors = $options['maxCoercionErrors'] ?? Values::DEFAULT_MAX_ERRORS;
        $operation = self::executedOperation($document, $operationName);
        if ($operation === null) {
            return [[], 0];
        }

        $rule = new class($maxQueryComplexity, $operation) extends QueryComplexity {
            protected OperationDefinitionNode $operation;

            public function __construct(int $maxQueryComplexity, OperationDefinitionNode $operation)
            {
                parent::__construct($maxQueryComplexity === 0 ? PHP_INT_MAX : $maxQueryComplexity);
                $this->operation = $operation;
            }

            protected function analyzedOperations(DocumentNode $document): iterable
            {
                return [$this->operation];
            }
        };
        $rule->setRawVariableValues($variableValues);
        $rule->setMaxCoercionErrors($maxCoercionErrors);

        $errors = DocumentValidator::validate($schema, $document, [$rule], null, [
            'maxErrors' => PHP_INT_MAX,
            'hideSuggestions' => $options['hideSuggestions'] ?? DocumentValidator::DEFAULT_HIDE_SUGGESTIONS,
        ]);

        return [$errors, $rule->getQueryComplexity()];
    }

    /** Selects the operation like ReferenceExecutor::buildExecutionContext(), which takes the last of duplicate names. */
    protected static function executedOperation(DocumentNode $document, ?string $operationName): ?OperationDefinitionNode
    {
        $executedOperation = null;
        foreach ($document->definitions as $definition) {
            if (! $definition instanceof OperationDefinitionNode) {
                continue;
            }

            if ($operationName === null) {
                if ($executedOperation !== null) {
                    return null;
                }

                $executedOperation = $definition;
            } elseif (isset($definition->name) && $definition->name->value === $operationName) {
                $executedOperation = $definition;
            }
        }

        return $executedOperation;
    }
}
