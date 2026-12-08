<?php declare(strict_types=1);

namespace GraphQL\Type\Definition;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Values;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Type\Introspection;
use GraphQL\Type\Schema;

/**
 * @phpstan-type QueryPlanOptions array{
 *   groupImplementorFields?: bool,
 * }
 * @phpstan-type QueryPlanConstructorOptions array{
 *   groupImplementorFields?: bool,
 *   maxLookAheadFields?: int,
 * }
 * @phpstan-type AnalyzedFragment array{array<mixed>, array<string, mixed>}
 */
class QueryPlan
{
    /**
     * Map from type names to a list of fields referenced of that type.
     *
     * @var array<string, array<string, true>>
     */
    protected array $typeToFields = [];

    /** @var array<string, true> */
    protected array $referencedTypes = [];

    /** @var array<string, true> */
    protected array $referencedFields = [];

    protected Schema $schema;

    /** @var array<string, mixed> */
    protected array $queryPlan = [];

    /** @var array<string, mixed> */
    protected array $variableValues;

    /** @var array<string, FragmentDefinitionNode> */
    protected array $fragments;

    protected bool $groupImplementorFields;

    /** @var array<string, AnalyzedFragment> */
    protected array $analyzedFragments = [];

    protected LookAheadCounter $counter;

    /**
     * @param iterable<FieldNode> $fieldNodes
     * @param array<string, mixed> $variableValues
     * @param array<string, FragmentDefinitionNode> $fragments
     * @param QueryPlanConstructorOptions $options
     *
     * @throws \Exception
     * @throws Error
     * @throws InvariantViolation
     */
    public function __construct(ObjectType $parentType, Schema $schema, iterable $fieldNodes, array $variableValues, array $fragments, array $options = [])
    {
        $this->schema = $schema;
        $this->variableValues = $variableValues;
        $this->fragments = $fragments;
        $this->groupImplementorFields = $options['groupImplementorFields'] ?? false;
        $this->counter = new LookAheadCounter($options['maxLookAheadFields'] ?? ResolveInfo::MAX_LOOK_AHEAD_FIELDS);
        $this->analyzeQueryPlan($parentType, $fieldNodes);
    }

    /** @return array<string, mixed> */
    public function queryPlan(): array
    {
        return $this->queryPlan;
    }

    /** @return array<int, string> */
    public function getReferencedTypes(): array
    {
        return array_keys($this->referencedTypes);
    }

    public function hasType(string $type): bool
    {
        return isset($this->referencedTypes[$type]);
    }

    /**
     * TODO return array<string, true>.
     *
     * @return array<int, string>
     */
    public function getReferencedFields(): array
    {
        return array_keys($this->referencedFields);
    }

    public function hasField(string $field): bool
    {
        return isset($this->referencedFields[$field]);
    }

    /**
     * TODO return array<string, true>.
     *
     * @return array<int, string>
     */
    public function subFields(string $typename): array
    {
        return array_keys($this->typeToFields[$typename] ?? []);
    }

    /**
     * @param iterable<FieldNode> $fieldNodes
     *
     * @throws \Exception
     * @throws Error
     * @throws InvariantViolation
     */
    protected function analyzeQueryPlan(ObjectType $parentType, iterable $fieldNodes): void
    {
        $queryPlan = [];
        $implementors = [];
        foreach ($fieldNodes as $fieldNode) {
            if ($fieldNode->selectionSet === null) {
                continue;
            }

            $type = Type::getNamedType(
                $parentType->getField($fieldNode->name->value)->getType()
            );

            $subfields = $this->analyzeSelectionSet($fieldNode->selectionSet, $type, $implementors, []);
            $this->arrayMergeDeep($queryPlan, $subfields);
        }

        if ($this->groupImplementorFields) {
            $this->queryPlan = ['fields' => $queryPlan];

            if ($implementors !== []) {
                $this->queryPlan['implementors'] = $implementors;
            }
        } else {
            $this->queryPlan = $queryPlan;
        }
    }

    /**
     * @param Type&NamedType $parentType
     * @param array<string, mixed> $implementors
     * @param array<string, true> $enclosingTypeNames types that the fields of this fragment selection merge into
     *
     * @throws \Exception
     * @throws Error
     * @throws InvariantViolation
     *
     * @return array<mixed>
     */
    protected function analyzeSelectionSet(
        SelectionSetNode $selectionSet,
        Type $parentType,
        array &$implementors,
        array $enclosingTypeNames
    ): array {
        $parentTypeName = $parentType->name();
        $fields = [];
        $implementors = [];
        foreach ($selectionSet->selections as $selection) {
            $this->counter->countVisit();
            if ($selection instanceof FieldNode) {
                $fieldName = $selection->name->value;

                if ($fieldName === Introspection::TYPE_NAME_FIELD_NAME) {
                    continue;
                }

                assert($parentType instanceof HasFieldsType, 'ensured by query validation');
                $this->referencedFields[$fieldName] = true;
                $this->typeToFields[$parentTypeName][$fieldName] = true;
                $this->referenceFields($enclosingTypeNames, [$fieldName => true]);

                $type = $parentType->getField($fieldName);
                $selectionType = $type->getType();

                $subImplementors = [];
                $nestedSelectionSet = $selection->selectionSet;
                $subfields = $nestedSelectionSet === null
                    ? []
                    : $this->analyzeSubFields($selectionType, $nestedSelectionSet, $subImplementors);

                $fields[$fieldName] = [
                    'type' => $selectionType,
                    'fields' => $subfields,
                    'args' => Values::getArgumentValues($type, $selection, $this->variableValues),
                ];
                if ($this->groupImplementorFields && $subImplementors !== []) {
                    $fields[$fieldName]['implementors'] = $subImplementors;
                }
            } elseif ($selection instanceof FragmentSpreadNode) {
                $spreadName = $selection->name->value;
                $fragment = $this->fragments[$spreadName] ?? null;
                if ($fragment === null) {
                    continue;
                }

                $type = $this->schema->getType($fragment->typeCondition->name->value);
                assert($type instanceof Type, 'ensured by query validation');

                $analyzedFragment = $this->analyzedFragments[$spreadName] ?? null;
                if ($analyzedFragment === null) {
                    $fragmentEnclosingTypeNames = $this->fragmentEnclosingTypeNames(
                        $parentType,
                        $type,
                        $enclosingTypeNames
                    );
                    $analyzedFragment = $this->analyzeFragment($type, $fragment, $fragmentEnclosingTypeNames);
                    $this->analyzedFragments[$spreadName] = $analyzedFragment;
                    [$subfields, $subImplementors] = $analyzedFragment;
                } else {
                    $this->counter->countSelection($analyzedFragment);
                    [$subfields, $subImplementors] = $analyzedFragment;
                    if ($subfields !== []) {
                        $fragmentEnclosingTypeNames = $this->fragmentEnclosingTypeNames(
                            $parentType,
                            $type,
                            $enclosingTypeNames
                        );
                        $this->referenceFields($fragmentEnclosingTypeNames, $subfields);
                    }
                }

                $this->mergeFields($parentType, $type, $fields, $subfields, $implementors);
                $this->mergeSubImplementors($parentType, $fields, $subImplementors, $implementors);
            } elseif ($selection instanceof InlineFragmentNode) {
                $typeCondition = $selection->typeCondition;
                $type = $typeCondition === null
                    ? $parentType
                    : $this->schema->getType($typeCondition->name->value);
                assert($type instanceof Type, 'ensured by query validation');

                $subImplementors = [];
                $fragmentEnclosingTypeNames = $this->fragmentEnclosingTypeNames(
                    $parentType,
                    $type,
                    $enclosingTypeNames
                );
                $subfields = $this->analyzeSubFields(
                    $type,
                    $selection->selectionSet,
                    $subImplementors,
                    $fragmentEnclosingTypeNames
                );
                $this->mergeFields($parentType, $type, $fields, $subfields, $implementors);
                $this->mergeSubImplementors($parentType, $fields, $subImplementors, $implementors);
            }
        }

        // TODO evaluate whether abstract types without fields of their own belong in getReferencedTypes()
        $this->referencedTypes[$parentTypeName] = true;

        return $fields;
    }

    /**
     * @param array<string, true> $typeNames
     * @param array<mixed> $fields
     *
     * @throws Error
     */
    protected function referenceFields(array $typeNames, array $fields): void
    {
        foreach ($typeNames as $typeName => $_) {
            foreach ($fields as $fieldName => $__) {
                $this->counter->countVisit();
                $this->typeToFields[$typeName][$fieldName] = true;
            }
        }
    }

    /**
     * @param Type&NamedType $parentType
     * @param Type&NamedType $type
     * @param array<string, true> $enclosingTypeNames
     *
     * @throws Error
     *
     * @return array<string, true>
     */
    protected function fragmentEnclosingTypeNames(Type $parentType, Type $type, array $enclosingTypeNames): array
    {
        if ($this->groupsAsImplementor($parentType, $type)) {
            return [];
        }

        $parentTypeName = $parentType->name();
        $typeName = $type->name();
        if ($parentTypeName === $typeName) {
            return $enclosingTypeNames;
        }

        foreach ($enclosingTypeNames as $_) {
            $this->counter->countVisit();
        }

        $fragmentEnclosingTypeNames = $enclosingTypeNames + [$parentTypeName => true];
        unset($fragmentEnclosingTypeNames[$typeName]);

        return $fragmentEnclosingTypeNames;
    }

    /**
     * @param array<string, true> $enclosingTypeNames
     *
     * @throws \Exception
     * @throws Error
     *
     * @return AnalyzedFragment
     */
    protected function analyzeFragment(Type $type, FragmentDefinitionNode $fragment, array $enclosingTypeNames): array
    {
        $implementors = [];
        $fields = $this->analyzeSubFields($type, $fragment->selectionSet, $implementors, $enclosingTypeNames);

        return [$fields, $implementors];
    }

    /**
     * @param array<string, mixed> $implementors
     * @param array<string, true> $enclosingTypeNames
     *
     * @throws \Exception
     * @throws Error
     *
     * @return array<mixed>
     */
    protected function analyzeSubFields(
        Type $type,
        SelectionSetNode $selectionSet,
        array &$implementors = [],
        array $enclosingTypeNames = []
    ): array {
        $type = Type::getNamedType($type);

        return $type instanceof ObjectType || $type instanceof AbstractType
            ? $this->analyzeSelectionSet($selectionSet, $type, $implementors, $enclosingTypeNames)
            : [];
    }

    /**
     * @param Type&NamedType $parentType
     * @param Type&NamedType $type
     * @param array<mixed> $fields
     * @param array<mixed> $subfields
     * @param array<string, mixed> $implementors
     *
     * @throws Error
     */
    protected function mergeFields(
        Type $parentType,
        Type $type,
        array &$fields,
        array $subfields,
        array &$implementors
    ): void {
        if ($this->groupsAsImplementor($parentType, $type)) {
            $name = $type->name;
            assert(is_string($name));

            $implementors[$name]['type'] = $type;
            $implementors[$name]['fields'] ??= [];
            $this->arrayMergeDeep(
                $implementors[$name]['fields'],
                array_diff_key($subfields, $fields)
            );
            $this->arrayMergeDeep(
                $fields,
                array_intersect_key($subfields, $fields)
            );

            return;
        }

        $this->arrayMergeDeep($fields, $subfields, false);
    }

    /**
     * @param Type&NamedType $parentType
     * @param Type&NamedType $type
     */
    protected function groupsAsImplementor(Type $parentType, Type $type): bool
    {
        return $this->groupImplementorFields
            && $parentType instanceof AbstractType
            && ! $type instanceof AbstractType;
    }

    /**
     * Merges implementors collected within a fragment on an abstract type into the current selection.
     *
     * @param Type&NamedType $parentType
     * @param array<mixed> $fields
     * @param array<string, mixed> $subImplementors
     * @param array<string, mixed> $implementors
     *
     * @throws Error
     * @throws InvariantViolation
     */
    protected function mergeSubImplementors(
        Type $parentType,
        array &$fields,
        array $subImplementors,
        array &$implementors
    ): void {
        if (! $this->groupImplementorFields || $subImplementors === []) {
            return;
        }

        if ($parentType instanceof AbstractType) {
            foreach ($subImplementors as $name => $implementor) {
                if (! $this->schema->isSubType($parentType, $implementor['type'])) {
                    continue;
                }

                $implementors[$name] ??= [];
                $this->arrayMergeDeep($implementors[$name], $implementor);
            }

            return;
        }

        // A concrete parent type can only ever match the implementor of its own name
        $parentImplementor = $subImplementors[$parentType->name()] ?? null;
        if ($parentImplementor === null) {
            return;
        }

        $this->arrayMergeDeep($fields, $parentImplementor['fields']);
    }

    /**
     * Merges $array2 into $array1 recursively, visiting only $array2.
     * Unlike array_merge_recursive, a non-array value replaces the other side, lists merge by index, and field arguments merge by name only.
     *
     * @see https://stackoverflow.com/a/25712428
     *
     * @param array<mixed> $array1
     * @param array<mixed> $array2
     *
     * @throws Error
     */
    protected function arrayMergeDeep(array &$array1, array $array2, bool $array2Wins = true): void
    {
        foreach ($array2 as $key => $value) {
            $this->counter->countVisit();
            if (
                $key === 'args'
                && is_array($value)
                && is_array($array1['args'] ?? null)
                && ($array1['type'] ?? null) instanceof Type
            ) {
                $array1['args'] = $array2Wins
                    ? array_replace($array1['args'], $value)
                    : $array1['args'] + $value;
            } elseif (is_array($value) && isset($array1[$key]) && is_array($array1[$key])) {
                $this->arrayMergeDeep($array1[$key], $value, $array2Wins);
            } elseif ($array2Wins || ! array_key_exists($key, $array1)) {
                $array1[$key] = $value;
            }
        }
    }
}
