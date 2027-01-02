<?php declare(strict_types=1);

namespace GraphQL\Type\Validation;

use GraphQL\Error\InvariantViolation;
use GraphQL\Language\AST\ListValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\ObjectFieldNode;
use GraphQL\Language\AST\ObjectValueNode;
use GraphQL\Language\AST\ValueNode;
use GraphQL\Type\Definition\InputObjectField;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\SchemaValidationContext;

class InputObjectDefaultValueCircularRefs
{
    protected SchemaValidationContext $schemaValidationContext;

    /**
     * Tracks already visited fields to maintain O(N) and to ensure that cycles are not redundantly reported.
     *
     * @var array<string, bool>
     */
    protected array $visitedFields = [];

    /**
     * Fields and the nodes of their default values used to produce meaningful errors.
     *
     * @var array<int, array{string, (ValueNode&Node)|null}>
     */
    protected array $fieldPath = [];

    /**
     * Position in the field path.
     *
     * @var array<string, int>
     */
    protected array $fieldPathIndex = [];

    public function __construct(SchemaValidationContext $schemaValidationContext)
    {
        $this->schemaValidationContext = $schemaValidationContext;
    }

    /**
     * This does a straight-forward DFS to find cycles.
     * It does not terminate when a cycle was found but continues to explore the graph to find all possible cycles.
     *
     * @throws InvariantViolation
     */
    public function validate(InputObjectType $inputObj): void
    {
        // Start without any provided fields as a way to visit every field in this input object type and apply every default value.
        $this->detectObjectCycle($inputObj, []);
    }

    /**
     * @param array<string, ObjectFieldNode> $fieldNodes
     *
     * @throws InvariantViolation
     */
    protected function detectObjectCycle(InputObjectType $inputObj, array $fieldNodes): void
    {
        foreach ($inputObj->getFields() as $field) {
            if (isset($fieldNodes[$field->name])) {
                $this->detectValueCycle($field, $fieldNodes[$field->name]->value);
            } elseif (isset($field->config['defaultValueNode'])) {
                $this->detectFieldCycle($field, $field->config['defaultValueNode'], "{$inputObj->name}.{$field->name}");
            }
        }
    }

    /**
     * @param ValueNode&Node $value
     *
     * @throws InvariantViolation
     */
    protected function detectValueCycle(InputObjectField $field, ValueNode $value): void
    {
        if ($value instanceof ListValueNode) {
            foreach ($value->values as $itemNode) {
                $this->detectValueCycle($field, $itemNode);
            }

            return;
        }

        // Only input object type fields can result in a cycle.
        $namedFieldType = Type::getNamedType($field->getType());
        if (! $value instanceof ObjectValueNode || ! $namedFieldType instanceof InputObjectType) {
            return;
        }

        $fieldNodes = [];
        foreach ($value->fields as $fieldNode) {
            $fieldNodes[$fieldNode->name->value] = $fieldNode;
        }

        $this->detectObjectCycle($namedFieldType, $fieldNodes);
    }

    /**
     * @param ValueNode&Node $defaultValue
     *
     * @throws InvariantViolation
     */
    protected function detectFieldCycle(InputObjectField $field, ValueNode $defaultValue, string $fieldStr): void
    {
        if (isset($this->fieldPathIndex[$fieldStr])) {
            $cyclePath = array_slice($this->fieldPath, $this->fieldPathIndex[$fieldStr]);
            $via = count($cyclePath) > 1
                ? ' via the default values of: ' . implode(', ', array_column(array_slice($cyclePath, 1), 0))
                : '';

            $this->schemaValidationContext->reportError(
                "Invalid circular reference. The default value of Input Object field {$fieldStr} references itself{$via}.",
                array_column($cyclePath, 1)
            );

            return;
        }

        if (isset($this->visitedFields[$fieldStr])) {
            return;
        }

        $this->visitedFields[$fieldStr] = true;
        $this->fieldPathIndex[$fieldStr] = count($this->fieldPath);
        $this->fieldPath[] = [$fieldStr, $field->astNode->defaultValue ?? null];

        $this->detectValueCycle($field, $defaultValue);

        array_pop($this->fieldPath);
        unset($this->fieldPathIndex[$fieldStr]);
    }
}
