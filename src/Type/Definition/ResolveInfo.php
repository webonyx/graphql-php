<?php declare(strict_types=1);

namespace GraphQL\Type\Definition;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Values;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Type\Introspection;
use GraphQL\Type\Schema;

/**
 * Structure containing information useful for field resolution process.
 *
 * Passed as 4th argument to every field resolver.
 * See [docs on field resolving (data fetching)](data-fetching.md).
 *
 * @phpstan-import-type QueryPlanOptions from QueryPlan
 *
 * @phpstan-type Path list<string|int>
 * @phpstan-type ResolveInfoOptions array{
 *   maxLookAheadFields?: int,
 * }
 */
class ResolveInfo
{
    /**
     * How many fields, fragments and merged keys a look-ahead helper visits at most before it throws.
     *
     * @api
     */
    public const MAX_LOOK_AHEAD_FIELDS = 100000;

    protected const FIELD_MAP = 'field map';
    protected const ALIAS_MAP = 'alias map';
    protected const ALIAS_INFO = 'alias info';

    /**
     * The definition of the field being resolved.
     *
     * @api
     */
    public FieldDefinition $fieldDefinition;

    /**
     * The name of the field being resolved.
     *
     * @api
     */
    public string $fieldName;

    /**
     * Expected return type of the field being resolved.
     *
     * @api
     */
    public Type $returnType;

    /**
     * AST of all nodes referencing this field in the query.
     *
     * @api
     *
     * @var \ArrayObject<int, FieldNode>
     */
    public \ArrayObject $fieldNodes;

    /**
     * Parent type of the field being resolved.
     *
     * @api
     */
    public ObjectType $parentType;

    /**
     * Path to this field from the very root value.
     * When fields are aliased, the path includes aliases.
     *
     * @api
     *
     * @var list<string|int>
     *
     * @phpstan-var Path
     */
    public array $path;

    /**
     * Path to this field from the very root value.
     * This will never include aliases.
     *
     * @api
     *
     * @var list<string|int>
     *
     * @phpstan-var Path
     */
    public array $unaliasedPath;

    /**
     * Instance of a schema used for execution.
     *
     * @api
     */
    public Schema $schema;

    /**
     * AST of all fragments defined in query.
     *
     * @api
     *
     * @var array<string, FragmentDefinitionNode>
     */
    public array $fragments = [];

    /**
     * Root value passed to query execution.
     *
     * @api
     *
     * @var mixed
     */
    public $rootValue;

    /**
     * AST of operation definition node (query, mutation).
     *
     * @api
     */
    public OperationDefinitionNode $operation;

    /**
     * Array of variables passed to query execution.
     *
     * @api
     *
     * @var array<string, mixed>
     */
    public array $variableValues = [];

    /**
     * The variables as the client provided them, before coercion.
     *
     * Unvalidated client input that may include undeclared variables, so use $variableValues or the field arguments for decisions.
     * Null when the executor did not provide them.
     *
     * @api
     *
     * @var array<string, mixed>|null
     */
    public ?array $rawVariableValues = null;

    /**
     * How many fields, fragments and merged keys a look-ahead visits at most before it throws.
     *
     * @api
     */
    public int $maxLookAheadFields;

    /**
     * @param \ArrayObject<int, FieldNode> $fieldNodes
     * @param list<string|int> $path
     * @param array<string, FragmentDefinitionNode> $fragments
     * @param mixed|null $rootValue
     * @param array<string, mixed> $variableValues
     * @param list<string|int> $unaliasedPath
     * @param array<string, mixed>|null $rawVariableValues
     *
     * @phpstan-param Path $path
     * @phpstan-param Path $unaliasedPath
     * @phpstan-param ResolveInfoOptions $options
     */
    public function __construct(
        FieldDefinition $fieldDefinition,
        \ArrayObject $fieldNodes,
        ObjectType $parentType,
        array $path,
        Schema $schema,
        array $fragments,
        $rootValue,
        OperationDefinitionNode $operation,
        array $variableValues,
        array $unaliasedPath = [],
        ?array $rawVariableValues = null, // TODO make non-optional and move after $variableValues in next major release
        array $options = []
    ) {
        $this->fieldDefinition = $fieldDefinition;
        $this->fieldName = $fieldDefinition->name;
        $this->returnType = $fieldDefinition->getType();
        $this->fieldNodes = $fieldNodes;
        $this->parentType = $parentType;
        $this->path = $path;
        $this->unaliasedPath = $unaliasedPath;
        $this->schema = $schema;
        $this->fragments = $fragments;
        $this->rootValue = $rootValue;
        $this->operation = $operation;
        $this->variableValues = $variableValues;
        $this->rawVariableValues = $rawVariableValues;
        $this->maxLookAheadFields = $options['maxLookAheadFields'] ?? self::MAX_LOOK_AHEAD_FIELDS;
    }

    /**
     * Returns names of all fields selected in query for `$this->fieldName` up to `$depth` levels.
     *
     * Example:
     * {
     *   root {
     *     id
     *     nested {
     *       nested1
     *       nested2 {
     *         nested3
     *       }
     *     }
     *   }
     * }
     *
     * Given this ResolveInfo instance is a part of root field resolution, and $depth === 1, this method will return:
     * [
     *     'id' => true,
     *     'nested' => [
     *         'nested1' => true,
     *         'nested2' => true,
     *     ],
     * ]
     *
     * This method does not consider conditional typed fragments.
     * Use it with care for fields of interface and union types.
     *
     * @param int $depth How many levels to include in the output beyond the first
     *
     * @throws Error when the look-ahead visits more fields, fragments and merged keys than the maxLookAheadFields execution option, self::MAX_LOOK_AHEAD_FIELDS by default
     *
     * @return array<string, mixed>
     *
     * @api
     */
    public function getFieldSelection(int $depth = 0): array
    {
        $fields = [];
        $foldedFragments = [];
        $counter = new LookAheadCounter($this->maxLookAheadFields);

        foreach ($this->fieldNodes as $fieldNode) {
            $selectionSet = $fieldNode->selectionSet;
            if ($selectionSet !== null) {
                $this->mergeFieldSelections(
                    $fields,
                    $this->foldSelectionSet($selectionSet, $depth, $foldedFragments, $counter),
                    $counter
                );
            }
        }

        return $fields;
    }

    /**
     * Returns names and args of all fields selected in query for `$this->fieldName` up to `$depth` levels, including aliases.
     *
     * The result maps original field names to a map of selections for that field, including aliases.
     * For each of those selections, you can find the following keys:
     * - "args" contains the passed arguments for this field/alias (not on an union inline fragment)
     * - "type" contains the related Type instance found (will be the same for all aliases of a field)
     * - "selectionSet" contains potential nested fields of this field/alias (only on ObjectType).
     *   The structure is recursive from here.
     * - "unions" contains potential object types contained in an UnionType (only on UnionType).
     *   The structure is recursive from here and will go through the selectionSet of the object types.
     *
     * Example:
     * {
     *   root {
     *     id
     *     nested {
     *      nested1(myArg: 1)
     *      nested1Bis: nested1
     *     }
     *     alias1: nested {
     *       nested1(myArg: 2, mySecondAg: "test")
     *     }
     *     myUnion(myArg: 3) {
     *       ...on Nested {
     *         nested1(myArg: 4)
     *       }
     *       ...on MyCustomObject {
     *         nested3
     *       }
     *     }
     *   }
     * }
     *
     * Given this ResolveInfo instance is a part of root field resolution, $depth === 1, and fields "nested" represents an ObjectType named "Nested", this method will return:
     * [
     *     'id' => [
     *         'id' => [
     *              'args' => [],
     *              'type' => GraphQL\Type\Definition\IntType Object ( ... )),
     *         ],
     *     ],
     *     'nested' => [
     *         'nested' => [
     *             'args' => [],
     *             'type' => GraphQL\Type\Definition\ObjectType Object ( ... )),
     *             'selectionSet' => [
     *                 'nested1' => [
     *                     'nested1' => [
     *                          'args' => [
     *                              'myArg' => 1,
     *                          ],
     *                          'type' => GraphQL\Type\Definition\StringType Object ( ... )),
     *                      ],
     *                      'nested1Bis' => [
     *                          'args' => [],
     *                          'type' => GraphQL\Type\Definition\StringType Object ( ... )),
     *                      ],
     *                 ],
     *             ],
     *         ],
     *     ],
     *     'alias1' => [
     *         'alias1' => [
     *             'args' => [],
     *             'type' => GraphQL\Type\Definition\ObjectType Object ( ... )),
     *             'selectionSet' => [
     *                 'nested1' => [
     *                     'nested1' => [
     *                          'args' => [
     *                              'myArg' => 2,
     *                              'mySecondAg' => "test",
     *                          ],
     *                          'type' => GraphQL\Type\Definition\StringType Object ( ... )),
     *                      ],
     *                 ],
     *             ],
     *         ],
     *     ],
     *     'myUnion' => [
     *         'myUnion' => [
     *              'args' => [
     *                  'myArg' => 3,
     *              ],
     *              'type' => GraphQL\Type\Definition\UnionType Object ( ... )),
     *              'unions' => [
     *                  'Nested' => [
     *                      'type' => GraphQL\Type\Definition\ObjectType Object ( ... )),
     *                      'selectionSet' => [
     *                          'nested1' => [
     *                              'nested1' => [
     *                                  'args' => [
     *                                      'myArg' => 4,
     *                                  ],
     *                                  'type' => GraphQL\Type\Definition\StringType Object ( ... )),
     *                              ],
     *                          ],
     *                      ],
     *                  ],
     *                  'MyCustomObject' => [
     *                       'type' => GraphQL\Tests\Type\TestClasses\MyCustomType Object ( ... )),
     *                       'selectionSet' => [
     *                           'nested3' => [
     *                               'nested3' => [
     *                                   'args' => [],
     *                                   'type' => GraphQL\Type\Definition\StringType Object ( ... )),
     *                               ],
     *                           ],
     *                       ],
     *                   ],
     *              ],
     *          ],
     *      ],
     * ]
     *
     * @param int $depth How many levels to include in the output beyond the first
     *
     * @throws \Exception
     * @throws Error when the look-ahead visits more fields, fragments and merged keys than the maxLookAheadFields execution option, self::MAX_LOOK_AHEAD_FIELDS by default
     * @throws InvariantViolation
     *
     * @return array<string, mixed>
     *
     * @api
     */
    public function getFieldSelectionWithAliases(int $depth = 0): array
    {
        $fields = [];
        $foldedFragments = [];
        $argumentValues = [];
        $counter = new LookAheadCounter($this->maxLookAheadFields);

        foreach ($this->fieldNodes as $fieldNode) {
            $selectionSet = $fieldNode->selectionSet;
            if ($selectionSet !== null) {
                $field = $this->parentType->getField($fieldNode->name->value);
                $fieldType = $field->getType();

                $this->mergeAliasSelections(
                    $fields,
                    $this->foldSelectionWithAlias(
                        $selectionSet,
                        $depth,
                        $fieldType,
                        $foldedFragments,
                        $argumentValues,
                        $counter
                    ),
                    true,
                    $counter
                );
            }
        }

        return $fields;
    }

    /**
     * @param QueryPlanOptions $options
     *
     * @throws \Exception
     * @throws Error when the look-ahead visits more fields, fragments and merged keys than the maxLookAheadFields execution option, self::MAX_LOOK_AHEAD_FIELDS by default
     * @throws InvariantViolation
     */
    public function lookAhead(array $options = []): QueryPlan
    {
        return new QueryPlan(
            $this->parentType,
            $this->schema,
            $this->fieldNodes,
            $this->variableValues,
            $this->fragments,
            ['maxLookAheadFields' => $this->maxLookAheadFields] + $options
        );
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $foldedFragments
     *
     * @throws Error
     *
     * @return array<string, mixed>
     */
    protected function foldSelectionSet(
        SelectionSetNode $selectionSet,
        int $descend,
        array &$foldedFragments,
        LookAheadCounter $counter
    ): array {
        /** @var array<string, mixed> $fields */
        $fields = [];

        foreach ($selectionSet->selections as $selection) {
            $counter->countVisit();
            if ($selection instanceof FieldNode) {
                $nestedSelectionSet = $selection->selectionSet;
                $fieldSelection = $descend > 0 && $nestedSelectionSet !== null
                    ? $this->foldSelectionSet($nestedSelectionSet, $descend - 1, $foldedFragments, $counter)
                    : true;
                $this->mergeFieldSelections(
                    $fields,
                    [$selection->name->value => $fieldSelection],
                    $counter
                );
            } elseif ($selection instanceof FragmentSpreadNode) {
                $spreadName = $selection->name->value;
                $fragment = $this->fragments[$spreadName] ?? null;
                if ($fragment === null) {
                    continue;
                }

                $foldedFragment = $foldedFragments[$spreadName][$descend] ?? null;
                if ($foldedFragment === null) {
                    $foldedFragment = $this->foldSelectionSet(
                        $fragment->selectionSet,
                        $descend,
                        $foldedFragments,
                        $counter
                    );
                    $foldedFragments[$spreadName][$descend] = $foldedFragment;
                } else {
                    $counter->countSelection($foldedFragment);
                }

                $this->mergeFieldSelections($fields, $foldedFragment, $counter);
            } elseif ($selection instanceof InlineFragmentNode) {
                $inlineFragmentSelection = $this->foldSelectionSet(
                    $selection->selectionSet,
                    $descend,
                    $foldedFragments,
                    $counter
                );
                $this->mergeFieldSelections($fields, $inlineFragmentSelection, $counter);
            }
        }

        return $fields;
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $foldedFragments
     * @param array<int, array<string, mixed>> $argumentValues
     *
     * @throws \Exception
     * @throws Error
     * @throws InvariantViolation
     *
     * @return array<string, mixed>
     */
    protected function foldSelectionWithAlias(
        SelectionSetNode $selectionSet,
        int $descend,
        Type $parentType,
        array &$foldedFragments,
        array &$argumentValues,
        LookAheadCounter $counter
    ): array {
        /** @var array<string, mixed> $fields */
        $fields = [];

        if ($parentType instanceof WrappingType) {
            $parentType = $parentType->getInnermostType();
        }

        foreach ($selectionSet->selections as $selection) {
            $counter->countVisit();
            if ($selection instanceof FieldNode) {
                $fieldName = $selection->name->value;
                $aliasName = $selection->alias->value ?? $fieldName;

                if ($fieldName === Introspection::TYPE_NAME_FIELD_NAME) {
                    continue;
                }
                assert($parentType instanceof HasFieldsType, 'ensured by query validation');

                $aliasInfo = &$fields[$fieldName][$aliasName];

                $fieldDef = $parentType->getField($fieldName);

                $aliasInfo['args'] = $argumentValues[spl_object_id($selection)]
                    ??= Values::getArgumentValues($fieldDef, $selection, $this->variableValues);

                $fieldType = $fieldDef->getType();

                $namedFieldType = $fieldType;
                if ($namedFieldType instanceof WrappingType) {
                    $namedFieldType = $namedFieldType->getInnermostType();
                }

                $aliasInfo['type'] = $namedFieldType;

                if ($descend <= 0) {
                    continue;
                }

                $nestedSelectionSet = $selection->selectionSet;
                if ($nestedSelectionSet === null) {
                    continue;
                }

                if ($namedFieldType instanceof UnionType) {
                    $aliasInfo['unions'] = $this->foldSelectionWithAlias(
                        $nestedSelectionSet,
                        $descend,
                        $fieldType,
                        $foldedFragments,
                        $argumentValues,
                        $counter
                    );
                    continue;
                }

                $aliasInfo['selectionSet'] ??= [];
                $this->mergeAliasSelections(
                    $aliasInfo['selectionSet'],
                    $this->foldSelectionWithAlias(
                        $nestedSelectionSet,
                        $descend - 1,
                        $fieldType,
                        $foldedFragments,
                        $argumentValues,
                        $counter
                    ),
                    true,
                    $counter
                );
            } elseif ($selection instanceof FragmentSpreadNode) {
                $spreadName = $selection->name->value;
                $fragment = $this->fragments[$spreadName] ?? null;
                if ($fragment === null) {
                    continue;
                }

                $fieldType = $this->schema->getType($fragment->typeCondition->name->value);
                assert($fieldType instanceof Type, 'ensured by query validation');

                $foldedFragment = $foldedFragments[$spreadName][$descend] ?? null;
                if ($foldedFragment === null) {
                    $foldedFragment = $this->foldSelectionWithAlias(
                        $fragment->selectionSet,
                        $descend,
                        $fieldType,
                        $foldedFragments,
                        $argumentValues,
                        $counter
                    );
                    $foldedFragments[$spreadName][$descend] = $foldedFragment;
                } else {
                    $counter->countSelection($foldedFragment);
                }

                $this->mergeAliasSelections($fields, $foldedFragment, false, $counter);
            } elseif ($selection instanceof InlineFragmentNode) {
                $typeCondition = $selection->typeCondition;
                $fieldType = $typeCondition === null
                    ? $parentType
                    : $this->schema->getType($typeCondition->name->value);
                assert($fieldType instanceof Type, 'ensured by query validation');

                if ($parentType instanceof UnionType) {
                    assert($fieldType instanceof NamedType, 'ensured by query validation');
                    $fieldTypeInfo = &$fields[$fieldType->name()];
                    $fieldTypeInfo['type'] = $fieldType;
                    $fieldTypeInfo['selectionSet'] = $this->foldSelectionWithAlias(
                        $selection->selectionSet,
                        $descend,
                        $fieldType,
                        $foldedFragments,
                        $argumentValues,
                        $counter
                    );
                    continue;
                }

                $inlineFragmentSelection = $this->foldSelectionWithAlias(
                    $selection->selectionSet,
                    $descend,
                    $fieldType,
                    $foldedFragments,
                    $argumentValues,
                    $counter
                );
                $this->mergeAliasSelections($fields, $inlineFragmentSelection, false, $counter);
            }
        }

        return $fields;
    }

    /**
     * Merges $additions into $selections, keeping a subtree over a leaf.
     *
     * @param array<string, mixed> $selections
     * @param array<string, mixed> $additions
     *
     * @throws Error
     */
    protected function mergeFieldSelections(array &$selections, array $additions, LookAheadCounter $counter): void
    {
        foreach ($additions as $fieldName => $addition) {
            $counter->countVisit();
            if (is_array($addition) && is_array($selections[$fieldName] ?? null)) {
                $this->mergeFieldSelections($selections[$fieldName], $addition, $counter);
            } elseif (! is_array($selections[$fieldName] ?? null)) {
                $selections[$fieldName] = $addition;
            }
        }
    }

    /**
     * Merges $additions into $selections like array_replace_recursive(), but merges arguments by name only.
     *
     * @param array<mixed> $selections
     * @param array<mixed> $additions
     * @param self::FIELD_MAP|self::ALIAS_MAP|self::ALIAS_INFO $level
     *
     * @throws Error
     */
    protected function mergeAliasSelections(
        array &$selections,
        array $additions,
        bool $additionsWin,
        LookAheadCounter $counter,
        string $level = self::FIELD_MAP
    ): void {
        foreach ($additions as $key => $addition) {
            $counter->countVisit();
            if (
                $level === self::ALIAS_INFO
                && $key === 'args'
                && is_array($addition)
                && is_array($selections['args'] ?? null)
            ) {
                $selections['args'] = $additionsWin
                    ? array_replace($selections['args'], $addition)
                    : $selections['args'] + $addition;
            } elseif (is_array($addition) && is_array($selections[$key] ?? null)) {
                $nestedLevel = static::nestedLevel($selections, $key, $level);
                $this->mergeAliasSelections($selections[$key], $addition, $additionsWin, $counter, $nestedLevel);
            } elseif ($additionsWin || ! array_key_exists($key, $selections)) {
                $selections[$key] = $addition;
            }
        }
    }

    /**
     * A union member entry sits among aliases and holds a field map under selectionSet.
     *
     * @param array<mixed> $selection
     * @param array-key $key
     * @param self::FIELD_MAP|self::ALIAS_MAP|self::ALIAS_INFO $level
     *
     * @return self::FIELD_MAP|self::ALIAS_MAP|self::ALIAS_INFO
     */
    protected static function nestedLevel(array $selection, $key, string $level): string
    {
        if ($level === self::FIELD_MAP) {
            return self::ALIAS_MAP;
        }

        if (
            $level === self::ALIAS_MAP
            && ($key !== 'selectionSet' || ! ($selection['type'] ?? null) instanceof Type)
        ) {
            return self::ALIAS_INFO;
        }

        return self::FIELD_MAP;
    }
}
