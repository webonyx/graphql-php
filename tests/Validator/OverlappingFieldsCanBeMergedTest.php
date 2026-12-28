<?php declare(strict_types=1);

namespace GraphQL\Tests\Validator;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\Parser;
use GraphQL\Language\Printer;
use GraphQL\Language\SourceLocation;
use GraphQL\Tests\ErrorHelper;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\OverlappingFieldsCanBeMerged;

/**
 * @phpstan-import-type ValidationOptions from DocumentValidator
 */
final class OverlappingFieldsCanBeMergedTest extends ValidatorTestCase
{
    private const ARGUMENT_VALUES = ['1', '1.0', '"1"', '"""1"""', 'true', 'false', 'null', 'VALUE', '$value', '[]', '{}', '[1, 2]', '[2, 1]', '{ a: 1 }', '{ b: 1 }', '{ a: 2 }', '{ a: 1, a: 2 }', '{ a: 2, a: 1 }'];

    // Validate: Overlapping fields can be merged

    /** @see it('unique fields') */
    public function testUniqueFields(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment uniqueFields on Dog {
        name
        nickname
      }
        '
        );
    }

    /** @see it('identical fields') */
    public function testIdenticalFields(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment mergeIdenticalFields on Dog {
        name
        name
      }
        '
        );
    }

    /** @see it('identical fields with identical args') */
    public function testIdenticalFieldsWithIdenticalArgs(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment mergeIdenticalFieldsWithIdenticalArgs on Dog {
        doesKnowCommand(dogCommand: SIT)
        doesKnowCommand(dogCommand: SIT)
      }
        '
        );
    }

    /** @see it('identical fields with identical directives') */
    public function testIdenticalFieldsWithIdenticalDirectives(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment mergeSameFieldsWithSameDirectives on Dog {
        name @include(if: true)
        name @include(if: true)
      }
        '
        );
    }

    /** @see it('different args with different aliases') */
    public function testDifferentArgsWithDifferentAliases(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment differentArgsWithDifferentAliases on Dog {
        knowsSit : doesKnowCommand(dogCommand: SIT)
        knowsDown : doesKnowCommand(dogCommand: DOWN)
      }
        '
        );
    }

    /** @see it('different directives with different aliases') */
    public function testDifferentDirectivesWithDifferentAliases(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment differentDirectivesWithDifferentAliases on Dog {
        nameIfTrue : name @include(if: true)
        nameIfFalse : name @include(if: false)
      }
        '
        );
    }

    /** @see it('different skip/include directives accepted') */
    public function testDifferentSkipIncludeDirectivesAccepted(): void
    {
        // Note: Differing skip/include directives don't create an ambiguous return value.
        // They are acceptable in conditions where differing runtime values may have the same desired effect of including or skipping a field.
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment differentDirectivesWithDifferentAliases on Dog {
        name @include(if: true)
        name @include(if: false)
      }
    '
        );
    }

    /** @see it('Same aliases with different field targets') */
    public function testSameAliasesWithDifferentFieldTargets(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment sameAliasesWithDifferentFieldTargets on Dog {
        fido : name
        fido : nickname
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'fido',
                        '"name" and "nickname" are different fields'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('Same aliases allowed on non-overlapping fields') */
    public function testSameAliasesAllowedOnNonOverlappingFields(): void
    {
        // This is valid since no object can be both a "Dog" and a "Cat", thus these fields can never overlap.
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment sameAliasesWithDifferentFieldTargets on Pet {
        ... on Dog {
          name
        }
        ... on Cat {
          name: nickname
        }
      }
        '
        );
    }

    /** @see it('Alias masking direct field access') */
    public function testAliasMaskingDirectFieldAccess(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment aliasMaskingDirectFieldAccess on Dog {
        name : nickname
        name
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'name',
                        '"nickname" and "name" are different fields'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('different args, second adds an argument') */
    public function testDifferentArgsSecondAddsAnArgument(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment conflictingArgs on Dog {
        doesKnowCommand
        doesKnowCommand(dogCommand: HEEL)
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'doesKnowCommand',
                        'they have differing arguments'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('different args, second missing an argument') */
    public function testDifferentArgsSecondMissingAnArgument(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment conflictingArgs on Dog {
        doesKnowCommand(dogCommand: SIT)
        doesKnowCommand
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'doesKnowCommand',
                        'they have differing arguments'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('conflicting arg values') */
    public function testConflictingArgs(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment conflictingArgs on Dog {
        doesKnowCommand(dogCommand: SIT)
        doesKnowCommand(dogCommand: HEEL)
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'doesKnowCommand',
                        'they have differing arguments'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('allows different args where no conflict is possible') */
    public function testAllowsDifferentArgsWhereNoConflictIsPossible(): void
    {
        // This is valid since no object can be both a "Dog" and a "Cat", thus these fields can never overlap.
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment conflictingArgs on Pet {
        ... on Dog {
          name(surname: true)
        }
        ... on Cat {
          name
        }
      }
        '
        );
    }

    /** @see it('encounters conflict in fragments') */
    public function testEncountersConflictInFragments(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        ...A
        ...B
      }
      fragment A on Type {
        x: a
      }
      fragment B on Type {
        x: b
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"a" and "b" are different fields'),
                    [new SourceLocation(7, 9), new SourceLocation(10, 9)]
                ),
            ]
        );
    }

    /** @see it('reports each conflict once') */
    public function testReportsEachConflictOnce(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        f1 {
          ...A
          ...B
        }
        f2 {
          ...B
          ...A
        }
        f3 {
          ...A
          ...B
          x: c
        }
      }
      fragment A on Type {
        x: a
      }
      fragment B on Type {
        x: b
      }
    ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"a" and "b" are different fields'),
                    [new SourceLocation(18, 9), new SourceLocation(21, 9)]
                ),
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"c" and "a" are different fields'),
                    [new SourceLocation(14, 11), new SourceLocation(18, 9)]
                ),
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"c" and "b" are different fields'),
                    [new SourceLocation(14, 11), new SourceLocation(21, 9)]
                ),
            ]
        );
    }

    public function testReportsConflictWithinNestedInlineFragmentsOnce(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        ... on Type {
          ... {
            x: a
            x: b
          }
        }
      }
    ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"a" and "b" are different fields'),
                    [new SourceLocation(5, 13), new SourceLocation(6, 13)]
                ),
            ]
        );
    }

    public function testReportsConflictWithinFieldOfInlineFragmentOnce(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        ... on Type {
          f {
            x: a
            x: b
          }
        }
      }
    ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"a" and "b" are different fields'),
                    [new SourceLocation(5, 13), new SourceLocation(6, 13)]
                ),
            ]
        );
    }

    /** @see it('deep conflict') */
    public function testDeepConflict(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          x: a
        },
        field {
          x: b
        }
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'field',
                        [['x', '"a" and "b" are different fields']]
                    ),
                    [
                        new SourceLocation(3, 9),
                        new SourceLocation(4, 11),
                        new SourceLocation(6, 9),
                        new SourceLocation(7, 11),
                    ]
                ),
            ]
        );
    }

    /** @see it('deep conflict with multiple issues') */
    public function testDeepConflictWithMultipleIssues(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          x: a
          y: c
        },
        field {
          x: b
          y: d
        }
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'field',
                        [
                            ['x', '"a" and "b" are different fields'],
                            ['y', '"c" and "d" are different fields'],
                        ]
                    ),
                    [
                        new SourceLocation(3, 9),
                        new SourceLocation(4, 11),
                        new SourceLocation(5, 11),
                        new SourceLocation(7, 9),
                        new SourceLocation(8, 11),
                        new SourceLocation(9, 11),
                    ]
                ),
            ]
        );
    }

    /** @see it('does not compare subfields of incompatible parent calls') */
    public function testDoesNotCompareSubfieldsOfIncompatibleParentCalls(): void
    {
        $schema = BuildSchema::build('type Query { dog: Dog } type Dog { name: String, mother: Dog, father: Dog }');

        $this->expectFailsRuleWithSchema(
            $schema,
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            fragment incompatibleParents on Dog {
              parent: mother {
                value: name
              }
              parent: father {
                value: mother { name }
              }
            }
            GRAPHQL,
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('parent', '"mother" and "father" are different fields'),
                    [new SourceLocation(2, 3), new SourceLocation(5, 3)]
                ),
            ]
        );
    }

    /** @see it('still compares subfields of each compatible parent-call group') */
    public function testStillComparesSubfieldsOfEachCompatibleParentCallGroup(): void
    {
        $schema = BuildSchema::build('type Query { dog: Dog } type Dog { name: String, mother: Dog, father: Dog }');

        $this->expectFailsRuleWithSchema(
            $schema,
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            fragment mixedParents on Dog {
              parent: mother {
                value: name
              }
              parent: mother {
                value: mother { name }
              }
              parent: father { name }
            }
            GRAPHQL,
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('parent', [['value', '"name" and "mother" are different fields']]),
                    [
                        new SourceLocation(2, 3),
                        new SourceLocation(3, 5),
                        new SourceLocation(5, 3),
                        new SourceLocation(6, 5),
                    ]
                ),
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('parent', '"mother" and "father" are different fields'),
                    [new SourceLocation(2, 3), new SourceLocation(8, 3)]
                ),
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('parent', '"mother" and "father" are different fields'),
                    [new SourceLocation(5, 3), new SourceLocation(8, 3)]
                ),
            ]
        );
    }

    /** @see it('very deep conflict') */
    public function testVeryDeepConflict(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          deepField {
            x: a
          }
        },
        field {
          deepField {
            x: b
          }
        }
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'field',
                        [['deepField', [['x', '"a" and "b" are different fields']]]]
                    ),
                    [
                        new SourceLocation(3, 9),
                        new SourceLocation(4, 11),
                        new SourceLocation(5, 13),
                        new SourceLocation(8, 9),
                        new SourceLocation(9, 11),
                        new SourceLocation(10, 13),
                    ]
                ),
            ]
        );
    }

    /** @see it('reports deep conflict to nearest common ancestor') */
    public function testReportsDeepConflictToNearestCommonAncestor(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          deepField {
            x: a
          }
          deepField {
            x: b
          }
        },
        field {
          deepField {
            y
          }
        }
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'deepField',
                        [['x', '"a" and "b" are different fields']]
                    ),
                    [
                        new SourceLocation(4, 11),
                        new SourceLocation(5, 13),
                        new SourceLocation(7, 11),
                        new SourceLocation(8, 13),
                    ]
                ),
            ]
        );
    }

    /** @see it('reports deep conflict to nearest common ancestor in fragments') */
    public function testReportsDeepConflictToNearestCommonAncestorInFragments(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          ...F
        }
        field {
          ...F
        }
      }
      fragment F on T {
        deepField {
          deeperField {
            x: a
          }
          deeperField {
            x: b
          }
        }
        deepField {
          deeperField {
            y
          }
        }
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'deeperField',
                        [['x', '"a" and "b" are different fields']]
                    ),
                    [
                        new SourceLocation(12, 11),
                        new SourceLocation(13, 13),
                        new SourceLocation(15, 11),
                        new SourceLocation(16, 13),
                    ]
                ),
            ]
        );
    }

    /** @see it('reports deep conflict in nested fragments') */
    public function testReportsDeepConflictInNestedFragments(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          ...F
        }
        field {
          ...I
        }
      }
      fragment F on T {
        x: a
        ...G
      }
      fragment G on T {
        y: c
      }
      fragment I on T {
        y: d
        ...J
      }
      fragment J on T {
        x: b
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'field',
                        [
                            ['x', '"a" and "b" are different fields'],
                            ['y', '"c" and "d" are different fields'],
                        ]
                    ),
                    [
                        new SourceLocation(3, 9),
                        new SourceLocation(11, 9),
                        new SourceLocation(15, 9),
                        new SourceLocation(6, 9),
                        new SourceLocation(22, 9),
                        new SourceLocation(18, 9),
                    ]
                ),
            ]
        );
    }

    /** @see it('reports deep conflict after nested fragments') */
    public function testReportsDeepConflictAfterNestedFragments(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            fragment F on T {
              ...G
            }
            fragment G on T {
              ...H
            }
            fragment H on T {
              x: a
            }
            {
              x: b
              ...F
            }
            GRAPHQL,
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"b" and "a" are different fields'),
                    [new SourceLocation(11, 3), new SourceLocation(8, 3)]
                ),
            ]
        );
    }

    /** @see it('ignores unknown fragments') */
    public function testIgnoresUnknownFragments(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
      {
        field {
          ...Unknown
          ...Known
        }
      }
      fragment Known on T {
        field
        ...OtherUnknown
      }
        '
        );
    }

    // Describe: return types must be unambiguous

    /** @see it('conflicting return types which potentially overlap') */
    public function testConflictingReturnTypesWhichPotentiallyOverlap(): void
    {
        // This is invalid since an object could potentially be both the Object type IntBox and the interface type NonNullStringBox1.
        // While that condition does not exist in the current schema, the schema could expand in the future to allow this.
        // Thus it is invalid.
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ...on IntBox {
              scalar
            }
            ...on NonNullStringBox1 {
              scalar
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'scalar',
                        'they return conflicting types "Int" and "String!"'
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(8, 15),
                    ]
                ),
            ]
        );
    }

    /** @throws InvariantViolation */
    private function getSchema(): Schema
    {
        $SomeBox = new InterfaceType([
            'name' => 'SomeBox',
            'fields' => static function () use (&$SomeBox): array {
                return [
                    'deepBox' => ['type' => $SomeBox],
                    'unrelatedField' => ['type' => Type::string()],
                ];
            },
        ]);

        $StringBox = new ObjectType([
            'name' => 'StringBox',
            'interfaces' => [$SomeBox],
            'fields' => static function () use (&$StringBox, &$IntBox): array {
                self::assertInstanceOf(ObjectType::class, $StringBox);

                return [
                    'scalar' => ['type' => Type::string()],
                    'deepBox' => ['type' => $StringBox],
                    'unrelatedField' => ['type' => Type::string()],
                    'listStringBox' => ['type' => Type::listOf($StringBox)],
                    'stringBox' => ['type' => $StringBox],
                    'intBox' => ['type' => $IntBox],
                ];
            },
        ]);

        $IntBox = new ObjectType([
            'name' => 'IntBox',
            'interfaces' => [$SomeBox],
            'fields' => static function () use (&$StringBox, &$IntBox): array {
                return [
                    'scalar' => ['type' => Type::int()],
                    'deepBox' => ['type' => $IntBox],
                    'unrelatedField' => ['type' => Type::string()],
                    'listStringBox' => ['type' => Type::listOf($StringBox)],
                    'stringBox' => ['type' => $StringBox],
                    'intBox' => ['type' => $IntBox],
                ];
            },
        ]);

        $NonNullStringBox1 = new InterfaceType([
            'name' => 'NonNullStringBox1',
            'fields' => [
                'scalar' => ['type' => Type::nonNull(Type::string())],
            ],
        ]);

        $NonNullStringBox1Impl = new ObjectType([
            'name' => 'NonNullStringBox1Impl',
            'interfaces' => [$SomeBox, $NonNullStringBox1],
            'fields' => [
                'scalar' => ['type' => Type::nonNull(Type::string())],
                'unrelatedField' => ['type' => Type::string()],
                'deepBox' => ['type' => $SomeBox],
            ],
        ]);

        $NonNullStringBox2 = new InterfaceType([
            'name' => 'NonNullStringBox2',
            'fields' => [
                'scalar' => ['type' => Type::nonNull(Type::string())],
            ],
        ]);

        $NonNullStringBox2Impl = new ObjectType([
            'name' => 'NonNullStringBox2Impl',
            'interfaces' => [$SomeBox, $NonNullStringBox2],
            'fields' => [
                'scalar' => ['type' => Type::nonNull(Type::string())],
                'unrelatedField' => ['type' => Type::string()],
                'deepBox' => ['type' => $SomeBox],
            ],
        ]);

        $Connection = new ObjectType([
            'name' => 'Connection',
            'fields' => [
                'edges' => [
                    'type' => Type::listOf(new ObjectType([
                        'name' => 'Edge',
                        'fields' => [
                            'node' => [
                                'type' => new ObjectType([
                                    'name' => 'Node',
                                    'fields' => [
                                        'id' => ['type' => Type::id()],
                                        'name' => ['type' => Type::string()],
                                    ],
                                ]),
                            ],
                        ],
                    ])),
                ],
            ],
        ]);

        return new Schema([
            'query' => new ObjectType([
                'name' => 'QueryRoot',
                'fields' => [
                    'someBox' => ['type' => $SomeBox],
                    'connection' => ['type' => $Connection],
                ],
            ]),
            'types' => [$IntBox, $StringBox, $NonNullStringBox1Impl, $NonNullStringBox2Impl],
        ]);
    }

    /** @see it('compatible return shapes on different return types') */
    public function testCompatibleReturnShapesOnDifferentReturnTypes(): void
    {
        // In this case `deepBox` returns `SomeBox` in the first usage, and `StringBox` in the second usage.
        // These return types are not the same!
        // however this is valid because the return *shapes* are compatible.
        $this->expectPassesRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
      {
        someBox {
          ... on SomeBox {
            deepBox {
              unrelatedField
            }
          }
          ... on StringBox {
            deepBox {
              unrelatedField
            }
          }
        }
      }
        '
        );
    }

    /** @see it('disallows differing return types despite no overlap') */
    public function testDisallowsDifferingReturnTypesDespiteNoOverlap(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              scalar
            }
            ... on StringBox {
              scalar
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'scalar',
                        'they return conflicting types "Int" and "String"'
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(8, 15),
                    ]
                ),
            ]
        );
    }

    /** @see it('does not compare subfields after a response-type conflict') */
    public function testDoesNotCompareSubfieldsAfterAResponseTypeConflict(): void
    {
        $schema = BuildSchema::build(<<<'GRAPHQL'
        type Query { someBox: SomeBox }
        union SomeBox = StringBox | IntBox
        type StringBox { listNode: [Node] }
        type IntBox { node: Node }
        type Node { id: ID, name: String }
        GRAPHQL);

        $this->expectFailsRuleWithSchema(
            $schema,
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            {
              someBox {
                ... on StringBox {
                  parent: listNode { value: name }
                }
                ... on IntBox {
                  parent: node { value: id }
                }
              }
            }
            GRAPHQL,
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('parent', 'they return conflicting types "[Node]" and "Node"'),
                    [new SourceLocation(4, 7), new SourceLocation(7, 7)]
                ),
            ]
        );
    }

    /** @see it('reports correctly when a non-exclusive follows an exclusive') */
    public function testReportsCorrectlyWhenANonExclusiveFollowsAnExclusive(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              deepBox {
                ...X
              }
            }
          }
          someBox {
            ... on StringBox {
              deepBox {
                ...Y
              }
            }
          }
          memoed: someBox {
            ... on IntBox {
              deepBox {
                ...X
              }
            }
          }
          memoed: someBox {
            ... on StringBox {
              deepBox {
                ...Y
              }
            }
          }
          other: someBox {
            ...X
          }
          other: someBox {
            ...Y
          }
        }
        fragment X on SomeBox {
          scalar
        }
        fragment Y on SomeBox {
          scalar: unrelatedField
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'other',
                        [['scalar', '"scalar" and "unrelatedField" are different fields']]
                    ),
                    [
                        new SourceLocation(31, 11),
                        new SourceLocation(39, 11),
                        new SourceLocation(34, 11),
                        new SourceLocation(42, 11),
                    ]
                ),
            ]
        );
    }

    /** @see it('disallows differing return type nullability despite no overlap') */
    public function testDisallowsDifferingReturnTypeNullabilityDespiteNoOverlap(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on NonNullStringBox1 {
              scalar
            }
            ... on StringBox {
              scalar
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'scalar',
                        'they return conflicting types "String!" and "String"'
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(8, 15),
                    ]
                ),
            ]
        );
    }

    /** @see it('disallows differing return type list despite no overlap') */
    public function testDisallowsDifferingReturnTypeListDespiteNoOverlap(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              box: listStringBox {
                scalar
              }
            }
            ... on StringBox {
              box: stringBox {
                scalar
              }
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'box',
                        'they return conflicting types "[StringBox]" and "StringBox"'
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(10, 15),
                    ]
                ),
            ]
        );

        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              box: stringBox {
                scalar
              }
            }
            ... on StringBox {
              box: listStringBox {
                scalar
              }
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'box',
                        'they return conflicting types "StringBox" and "[StringBox]"'
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(10, 15),
                    ]
                ),
            ]
        );
    }

    /** @see it('disallows differing subfields') */
    public function testDisallowsDifferingSubfields(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              box: stringBox {
                val: scalar
                val: unrelatedField
              }
            }
            ... on StringBox {
              box: stringBox {
                val: scalar
              }
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'val',
                        '"scalar" and "unrelatedField" are different fields'
                    ),
                    [
                        new SourceLocation(6, 17),
                        new SourceLocation(7, 17),
                    ]
                ),
            ]
        );
    }

    /** @see it('disallows differing deep return types despite no overlap') */
    public function testDisallowsDifferingDeepReturnTypesDespiteNoOverlap(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              box: stringBox {
                scalar
              }
            }
            ... on StringBox {
              box: intBox {
                scalar
              }
            }
          }
        }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'box',
                        [['scalar', 'they return conflicting types "String" and "Int"']]
                    ),
                    [
                        new SourceLocation(5, 15),
                        new SourceLocation(6, 17),
                        new SourceLocation(10, 15),
                        new SourceLocation(11, 17),
                    ]
                ),
            ]
        );
    }

    /** @see it('allows non-conflicting overlapping types') */
    public function testAllowsNonConflictingOverlappingTypes(): void
    {
        $this->expectPassesRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ... on IntBox {
              scalar: unrelatedField
            }
            ... on StringBox {
              scalar
            }
          }
        }
        '
        );
    }

    /** @see it('same wrapped scalar return types') */
    public function testSameWrappedScalarReturnTypes(): void
    {
        $this->expectPassesRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ...on NonNullStringBox1 {
              scalar
            }
            ...on NonNullStringBox2 {
              scalar
            }
          }
        }
        '
        );
    }

    /** @see it('allows inline fragments without type condition') */
    public function testAllowsInlineTypelessFragments(): void
    {
        $this->expectPassesRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          a
          ... {
            a
          }
        }
        '
        );
    }

    /** @see it('compares deep types including list') */
    public function testComparesDeepTypesIncludingList(): void
    {
        $this->expectFailsRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          connection {
            ...edgeID
            edges {
              node {
                id: name
              }
            }
          }
        }

        fragment edgeID on Connection {
          edges {
            node {
              id
            }
          }
        }
      ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'edges',
                        [['node', [['id', '"name" and "id" are different fields']]]]
                    ),
                    [
                        new SourceLocation(5, 13),
                        new SourceLocation(6, 15),
                        new SourceLocation(7, 17),
                        new SourceLocation(14, 11),
                        new SourceLocation(15, 13),
                        new SourceLocation(16, 15),
                    ]
                ),
            ]
        );
    }

    /** @see it('ignores unknown types') */
    public function testIgnoresUnknownTypes(): void
    {
        $this->expectPassesRuleWithSchema(
            $this->getSchema(),
            new OverlappingFieldsCanBeMerged(),
            '
        {
          someBox {
            ...on UnknownType {
              scalar
            }
            ...on NonNullStringBox2 {
              scalar
            }
          }
        }
        '
        );
    }

    /** @see it('works for field names that are JS keywords') */
    public function testWorksForFieldNamesThatAreJsKeywords(): void
    {
        $schema = BuildSchema::build('type Foo { constructor: String } type Query { foo: Foo }');

        $this->expectPassesRuleWithSchema($schema, new OverlappingFieldsCanBeMerged(), '{ foo { constructor } }');
    }

    public function testErrorMessageContainsHintForAliasConflict(): void
    {
        // The error template should end with a hint for the user to try using different aliases.
        $error = OverlappingFieldsCanBeMerged::fieldsConflictMessage('x', '"a" and "b" are different fields');
        $hint = 'Use different aliases on the fields to fetch both if this was intentional.';

        self::assertStringEndsWith($hint, $error);
    }

    /** @see it('does not infinite loop on recursive fragment') */
    public function testDoesNotInfiniteLoopOnRecursiveFragment(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
        fragment fragA on Human { name, relatives { name, ...fragA } }
        '
        );
    }

    /** @see it('does not infinite loop on immediately recursive fragment') */
    public function testDoesNotInfiniteLoopOnImmeditelyRecursiveFragment(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
        fragment fragA on Human { name, ...fragA }
        '
        );
    }

    /** @see it('does not infinite loop on recursive fragment with a field named after fragment') */
    public function testDoesNotInfiniteLoopOnRecursiveFragmentWithAFieldNamedAfterFragment(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            {
              ...fragA
              fragA
            }

            fragment fragA on Query { ...fragA }
            GRAPHQL
        );
    }

    /** @see it('finds invalid cases even with field named after fragment') */
    public function testFindsInvalidCasesEvenWithFieldNamedAfterFragment(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            {
              fragA
              ...fragA
            }

            fragment fragA on Type {
              fragA: b
            }
            GRAPHQL,
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage('fragA', '"fragA" and "b" are different fields'),
                    [new SourceLocation(2, 3), new SourceLocation(7, 3)]
                ),
            ]
        );
    }

    /** @see it('does not infinite loop on transitively recursive fragment') */
    public function testDoesNotInfiniteLoopOnTransitivelyRecursiveFragment(): void
    {
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            '
        fragment fragA on Human { name, ...fragB }
        fragment fragB on Human { name, ...fragC }
        fragment fragC on Human { name, ...fragA }
        '
        );
    }

    /** @see it('does not infinite loop on recursive fragments separated by fields') */
    public function testDoesNotInfiniteLoopOnRecursiveFragmentsSeparatedByFields(): void
    {
        // graphql-js accepts this and leaves the cycle to NoFragmentCycles.
        // This rule compares deeper and deeper until it reaches the depth limit.
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            {
              ...fragA
              ...fragB
            }

            fragment fragA on T {
              x {
                ...fragA
                x {
                  ...fragA
                }
              }
            }

            fragment fragB on T {
              x {
                ...fragB
                x {
                  ...fragB
                }
              }
            }
            GRAPHQL,
            [ErrorHelper::create('Field comparison depth limit reached. Validation aborted.')]
        );
    }

    /** @see it('rechecks field-to-fragment comparisons when parents can overlap') */
    public function testRechecksFieldToFragmentComparisonsWhenParentsCanOverlap(): void
    {
        $schema = BuildSchema::build(<<<'GRAPHQL'
        type Query { item: Item }
        interface Item { child: Leaf }
        type A implements Item { child: Leaf }
        type B implements Item { child: Leaf }
        type Leaf { first: Int second: Int }
        GRAPHQL);

        $document = Parser::parse(<<<'GRAPHQL'
        {
          item {
            ...Left
            ... on B { child { ...Right ...RightAgain } }
          }
          other: item {
            ...Left
            ... on A { child { ...Right } }
          }
        }
        fragment Left on A { child { value: first } }
        fragment Right on Leaf { value: second }
        fragment RightAgain on Leaf { ...Right }
        GRAPHQL);

        $errors = DocumentValidator::validate($schema, $document, [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Fields "child" conflict because subfields "value" conflict because "first" and "second" are different fields. Use different aliases on the fields to fetch both if this was intentional.',
            $errors[0]->getMessage()
        );
    }

    public function testManyRepeatedFieldsDoNotCauseQuadraticBlowup(): void
    {
        $repeatedFields = str_repeat('name ', 3000);
        $query = "
      fragment manyRepeatedFields on Dog {
        {$repeatedFields}
      }
        ";
        $this->expectPassesRule(
            new OverlappingFieldsCanBeMerged(),
            $query
        );
    }

    public function testManyRepeatedFieldsWithConflictStillDetected(): void
    {
        $repeatedFields = str_repeat('name ', 100);
        $query = "
      fragment conflictsAmongMany on Dog {
        {$repeatedFields}
        name: nickname
      }
        ";

        $rule = new OverlappingFieldsCanBeMerged();
        $errors = DocumentValidator::validate(self::getTestSchema(), Parser::parse($query), [$rule]);

        self::assertNotEmpty($errors);
        self::assertStringContainsString(
            '"name" and "nickname" are different fields',
            $errors[0]->getMessage(),
        );
    }

    public function testInlineFragmentsDontCauseQuadraticBlowup(): void
    {
        $schema = BuildSchema::build('type Query { field: Node }  type Node { f: Node, g: Node, x: String }');

        $innerFragments = implode(' ', array_fill(0, 100, '... on Node { x }'));
        $outerFragments = implode(' ', array_fill(0, 100, "... on Node { f { {$innerFragments} } }"));
        $query = "{ field { {$outerFragments} } }";

        $rule = new OverlappingFieldsCanBeMerged();
        $errors = DocumentValidator::validate($schema, Parser::parse($query), [$rule]);

        self::assertSame([], $errors);
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-vfv6-vf9f-x8h6 */
    public function testStopsAfterTooManyConflicts(): void
    {
        $schema = BuildSchema::build('type Query { f(x: String): String }');

        $fields = implode(' ', array_map(static fn (int $i): string => "f(x: \"{$i}\")", range(0, 299)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field conflict limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    public function testReportsConflictsUpToTheCap(): void
    {
        $schema = BuildSchema::build('type Query { f(x: Int): Int }');

        $fields = implode(' ', array_map(static fn (int $i): string => "a{$i}: f(x: 1) a{$i}: f(x: 2)", range(1, 100)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(100, $errors);
    }

    public function testLocatesTheConflictThatExceedsTheCap(): void
    {
        $schema = BuildSchema::build('type Query { f(x: Int): Int }');

        $fields = implode(' ', array_map(static fn (int $i): string => "a{$i}: f(x: 1) a{$i}: f(x: 2)", range(1, 101)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field conflict limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
        self::assertCount(2, $errors[0]->getLocations());
    }

    public function testLowersTheConflictCapWithMaxFieldConflicts(): void
    {
        $schema = BuildSchema::build('type Query { f(x: Int): Int }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ a: f(x: 1) a: f(x: 2) b: f(x: 1) b: f(x: 2) }'), [new OverlappingFieldsCanBeMerged()], null, ['maxFieldConflicts' => 1]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field conflict limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-m2cj-8m56-p4p4 */
    public function testStopsComparingFragmentsAfterTooManyComparisons(): void
    {
        $schema = BuildSchema::build('type Query { hello: String }');

        $spreads = implode(' ', array_map(static fn (int $i): string => "...F{$i}", range(0, 999)));
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment F{$i} on Query { hello }", range(0, 999)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$spreads} } {$fragments}"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison work limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    /** @return iterable<array{string}> */
    public static function deepFragmentChains(): iterable
    {
        $range = range(0, 9999);

        yield 'fragments nested in fields' => [self::fragmentsNestedInFields(10000)];
        yield 'fragment pairs spread directly' => [
            '{ a { ...P0 ...Q0 } } '
            . implode(' ', array_map(static fn (int $i): string => "fragment P{$i} on A { ...P" . ($i + 1) . ' } fragment Q' . $i . ' on A { ...Q' . ($i + 1) . ' }', $range))
            . ' fragment P10000 on A { f(x: 1) } fragment Q10000 on A { f(x: 2) }',
        ];
        yield 'fragments spread directly' => [
            '{ a { f(x: 3) ...P0 } } '
            . implode(' ', array_map(static fn (int $i): string => "fragment P{$i} on A { ...P" . ($i + 1) . ' }', $range))
            . ' fragment P10000 on A { f(x: 1) }',
        ];
    }

    /**
     * @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-64g5-xmf8-4gxm
     *
     * @dataProvider deepFragmentChains
     */
    public function testStopsComparingTooDeeplyNestedFragments(string $query): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { a: A f(x: Int): Int }');
        $errors = DocumentValidator::validate($schema, Parser::parse($query, ['recursionLimit' => 0]), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison depth limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    /** @return iterable<array{int, non-empty-string}> */
    public static function fragmentChainsAroundTheDepthLimit(): iterable
    {
        yield 'at the limit' => [256, 'Fields "a" conflict because subfields "a" conflict because'];
        yield 'beyond the limit' => [257, 'Field comparison depth limit reached. Validation aborted.'];
    }

    /**
     * @dataProvider fragmentChainsAroundTheDepthLimit
     *
     * @param non-empty-string $expectedMessageStart
     */
    public function testComparesFragmentChainsUpToTheDepthLimit(int $depth, string $expectedMessageStart): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { a: A f(x: Int): Int }');
        $errors = DocumentValidator::validate($schema, Parser::parse(self::fragmentsNestedInFields($depth), ['recursionLimit' => 0]), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringStartsWith($expectedMessageStart, $errors[0]->getMessage());
    }

    private static function fragmentsNestedInFields(int $depth): string
    {
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment P{$i} on A { a { ...P" . ($i + 1) . ' } } fragment Q' . $i . ' on A { a { ...Q' . ($i + 1) . ' } }', range(0, $depth - 1)));

        return "{ a { ...P0 ...Q0 } } {$fragments} fragment P{$depth} on A { f(x: 1) } fragment Q{$depth} on A { f(x: 2) }";
    }

    public function testStopsAfterTooManyFieldComparisons(): void
    {
        $schema = BuildSchema::build('type Query { node: Node } type Node { id: ID }');

        $fields = implode(' ', array_map(static fn (int $i): string => "node { id{$i}: id }", range(0, 19)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} }"), [new OverlappingFieldsCanBeMerged()], null, ['maxFieldComparisonWork' => 100]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison work limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    public function testKeepsRepeatedFieldsWithInlineFragmentsOnDifferentTypes(): void
    {
        $schema = BuildSchema::build('interface I { id: ID } type A implements I { id: ID, v: Int } type B implements I { id: ID, v: String } type Query { i: I }');
        $errors = DocumentValidator::validate($schema, Parser::parse('{ i { ... on A { v } } i { ... on B { v } } }'), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
    }

    public function testKeepsRepeatedFieldsWithDifferentlyAliasedSubfields(): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { f: Int g: Int h: Int }');
        $errors = DocumentValidator::validate($schema, Parser::parse('{ a { f: g } a { g } a { g: h } }'), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
    }

    /** @return iterable<array{ValidationOptions}> */
    public static function validationOptions(): iterable
    {
        yield 'completed' => [[]];
        yield 'comparison work limit' => [['maxFieldComparisonWork' => 0]];
        yield 'conflict limit' => [['maxFieldConflicts' => 0]];
        yield 'error limit' => [['maxErrors' => 0]];
    }

    /**
     * @dataProvider validationOptions
     *
     * @param ValidationOptions $options
     */
    public function testReleasesCachesAfterValidation(array $options): void
    {
        $schema = BuildSchema::build('type Query { f(x: Int): Int o: Query }');
        $rule = new class extends OverlappingFieldsCanBeMerged {
            public function cachedCount(): int
            {
                return count($this->cachedFieldsAndFragmentNames)
                    + count($this->cachedFragmentFieldsAndFragmentNames)
                    + count($this->selectionSetFingerprints)
                    + count($this->printedValues)
                    + count($this->sameFieldArguments);
            }

            public function hasComparedFragments(string $fragmentName1, string $fragmentName2): bool
            {
                return $this->comparedFragmentPairs->has($fragmentName1, $fragmentName2, false);
            }
        };

        DocumentValidator::validate($schema, Parser::parse('{ ...A ...B f(x: 1) f(x: 1) f(x: 2) o { f(x: 1) } o { f(x: 1) } } fragment A on Query { f(x: 1) } fragment B on Query { f(x: 2) }'), [$rule], null, $options);

        self::assertSame(0, $rule->cachedCount());
        self::assertFalse($rule->hasComparedFragments('A', 'B'));
    }

    public function testStopsComparingFragmentsWithoutCommonResponseNames(): void
    {
        $schema = BuildSchema::build('type Query { hello: String }');

        $spreads = implode(' ', array_map(static fn (int $i): string => "...F{$i}", range(0, 999)));
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment F{$i} on Query { hello{$i}: hello }", range(0, 999)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$spreads} } {$fragments}"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison work limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    public function testStopsComparingUndefinedFragments(): void
    {
        $schema = BuildSchema::build('type Query { hello: String }');

        $spreads = implode(' ', array_map(static fn (int $i): string => "...F{$i}", range(0, 1499)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$spreads} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison work limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    public function testCountsRepeatedFragmentComparisons(): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { hello: String }');

        $spreads = implode(' ', array_map(static fn (int $i): string => "...F{$i}", range(0, 199)));
        $fields = implode(' ', array_map(static fn (int $i): string => "a { hello{$i}: hello {$spreads} }", range(0, 29)));
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment F{$i} on A { hello }", range(0, 199)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} } {$fragments}"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Field comparison work limit reached. Validation aborted.',
            $errors[0]->getMessage(),
        );
    }

    public function testAcceptsSharedFragmentsSpreadByManyFragments(): void
    {
        $schema = BuildSchema::build('type Query { u: U } type U { a: String, b: String, c: String }');

        $leafSpreads = implode(' ', array_map(static fn (int $j): string => "...L{$j}", range(1, 50)));
        $leafFragments = implode(' ', array_map(static fn (int $j): string => "fragment L{$j} on U { a b }", range(1, 50)));
        $midFragments = implode(' ', array_map(static fn (int $i): string => "fragment M{$i} on U { c {$leafSpreads} }", range(1, 50)));
        $midSpreads = implode(' ', array_map(static fn (int $i): string => "...M{$i}", range(1, 50)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ u { {$midSpreads} } } {$midFragments} {$leafFragments}"), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    public function testChargesComparedArgumentsToTheBudget(): void
    {
        $schema = BuildSchema::build('type Query { f: Int }');

        $arguments = implode(' ', array_map(static fn (int $i): string => "a{$i}: 1", range(0, 199)));
        $reversedArguments = implode(' ', array_map(static fn (int $i): string => "a{$i}: 1", range(199, 0, -1)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ f({$arguments}) f({$reversedArguments}) }"), [new OverlappingFieldsCanBeMerged()], null, ['maxFieldComparisonWork' => 100]);

        self::assertCount(1, $errors);
        self::assertSame('Field comparison work limit reached. Validation aborted.', $errors[0]->getMessage());
    }

    public function testChargesNonIdenticalTypeChecksToTheBudget(): void
    {
        $schema = BuildSchema::build('interface I { id: ID } type A implements I { id: ID, v: [[[Int]]] } type B implements I { id: ID, v: [[[Int]]] } type Query { i: I }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ i { ... on A { v } ... on B { v } } }'), [new OverlappingFieldsCanBeMerged()], null, ['maxFieldComparisonWork' => 4]);

        self::assertCount(1, $errors);
        self::assertSame('Field comparison work limit reached. Validation aborted.', $errors[0]->getMessage());
    }

    public function testAbbreviatesLongConflictMessages(): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { f(x: Int): Int }');

        $fields1 = implode(' ', array_map(static fn (int $i): string => "x{$i}: f(x: 1)", range(0, 99)));
        $fields2 = implode(' ', array_map(static fn (int $i): string => "x{$i}: f(x: 2)", range(0, 99)));
        $errors = DocumentValidator::validate($schema, Parser::parse("{ a { {$fields1} } a { {$fields2} } }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringEndsWith('.... Use different aliases on the fields to fetch both if this was intentional.', $errors[0]->getMessage());
        self::assertCount(40, $errors[0]->getLocations());
    }

    public function testCountsNestedConflictOnce(): void
    {
        $schema = BuildSchema::build('type Query { a: A } type A { a: A, f(x: Int): Int }');

        $nesting = str_repeat('a { ', 150);
        $closing = str_repeat('} ', 150);
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$nesting} f(x: 1) {$closing} {$nesting} f(x: 2) {$closing} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringStartsWith(
            'Fields "a" conflict because subfields "a" conflict because subfields "a" conflict because',
            $errors[0]->getMessage(),
        );
        self::assertCount(40, $errors[0]->getLocations());

        $locations = $errors[0]->getLocations();
        self::assertSame(604, $locations[19]->column);
        self::assertSame(1514, $locations[39]->column);
    }

    public function testDeduplicatesRepeatedFieldsBetweenSelectionSets(): void
    {
        $schema = BuildSchema::build('type Query { root: Root } type Root { node: Node, id: ID } type Node { id: ID }');

        $fields = str_repeat('node { __typename } ', 400);
        $errors = DocumentValidator::validate($schema, Parser::parse("{ root { {$fields} } root { {$fields} id } }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-2434-pxcq-p9rj */
    public function testDeduplicatesRepeatedFieldsWithSubSelections(): void
    {
        $schema = BuildSchema::build('type Query { node: Node } type Node { id: ID }');

        $fields = str_repeat('node { __typename } ', 400);
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$fields} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    /** @see it('finds invalid case even with immediately recursive fragment') */
    public function testFindInvalidCaseEvenWithImmediatelyRecursiveFragment(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment sameAliasesWithDifferentFieldTargets on Dob {
        ...sameAliasesWithDifferentFieldTargets
        fido: name
        fido: nickname
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'fido',
                        '"name" and "nickname" are different fields'
                    ),
                    [
                        new SourceLocation(4, 9),
                        new SourceLocation(5, 9),
                    ]
                ),
            ]
        );
    }

    /** @see it('different args, first has two, second missing one') */
    public function testDifferentArgsFirstHasTwoSecondMissingOne(): void
    {
        $this->expectFailsRule(
            new OverlappingFieldsCanBeMerged(),
            '
      fragment conflictingArgs on Dog {
        doesKnowCommand(dogCommand: SIT, atExpertLevel: true)
        doesKnowCommand(dogCommand: SIT)
      }
        ',
            [
                ErrorHelper::create(
                    OverlappingFieldsCanBeMerged::fieldsConflictMessage(
                        'doesKnowCommand',
                        'they have differing arguments'
                    ),
                    [new SourceLocation(3, 9), new SourceLocation(4, 9)]
                ),
            ]
        );
    }

    /** @see it('conflicting arg names') */
    public function testConflictingArgNames(): void
    {
        $schema = BuildSchema::build('type Query { isAtLocation(x: Int, y: Int): Boolean }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ isAtLocation(x: 0) isAtLocation(y: 0) }'), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertSame(
            'Fields "isAtLocation" conflict because they have differing arguments. Use different aliases on the fields to fetch both if this was intentional.',
            $errors[0]->getMessage(),
        );
    }

    /** @see it('allows different order of args') */
    public function testAllowsDifferentOrderOfArgs(): void
    {
        $schema = BuildSchema::build('type Query { someField(a: String, b: String): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ someField(a: null, b: null) someField(b: null, a: null) }'), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    /** @see it('allows different order of input object fields in arg values') */
    public function testAllowsDifferentOrderOfInputObjectFieldsInArgValues(): void
    {
        $schema = BuildSchema::build('input SomeInput { a: String, b: String } type Query { someField(arg: SomeInput): String }');

        $this->expectPassesRuleWithSchema(
            $schema,
            new OverlappingFieldsCanBeMerged(),
            <<<'GRAPHQL'
            {
              someField(arg: { a: null, b: null })
              someField(arg: { b: null, a: null })
            }
            GRAPHQL
        );
    }

    /** @see it('accepts several overlapping fields with identical values') */
    public function testAcceptsSeveralOverlappingFieldsWithIdenticalValues(): void
    {
        $schema = BuildSchema::build('type Query { field(value: Int): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ field(value: 1) field(value: 1) field(value: 1) }'), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    /** @see it('compares wrapped return types across object types') */
    public function testComparesWrappedReturnTypesAcrossObjectTypes(): void
    {
        $schema = BuildSchema::build('type Query { result: Result } union Result = A | B type A { value: [Int!]! } type B { value: [String!]! }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ result { ... on A { value value } ... on B { value value } } }'), [new OverlappingFieldsCanBeMerged()]);

        // graphql-js reports four conflicts, one per pair of occurrences.
        // PHP keeps the first occurrence on each type before comparing fields.
        self::assertCount(1, $errors);
        self::assertSame(
            'Fields "value" conflict because they return conflicting types "[Int!]!" and "[String!]!". Use different aliases on the fields to fetch both if this was intentional.',
            $errors[0]->getMessage(),
        );
    }

    /** @see it('retains the first described conflict when abbreviating locations') */
    public function testRetainsTheFirstDescribedConflictWhenAbbreviatingLocations(): void
    {
        $schema = BuildSchema::build('type Query { child: Query, left: Int, right: Int }');

        $nesting = str_repeat('child { ', 10);
        $closing = str_repeat(' }', 10);
        $left = "early: child { cause: left } middle: {$nesting} leaf: left {$closing} late: {$nesting} leaf: left {$closing}";
        $right = "early: child { cause: right } middle: {$nesting} leaf: right {$closing} late: {$nesting} leaf: right {$closing}";
        $errors = DocumentValidator::validate($schema, Parser::parse("{ child { {$left} } child { {$right} } }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('subfields "early" conflict', $errors[0]->getMessage());
        self::assertCount(40, $errors[0]->getLocations());
        self::assertCount(2, self::fieldNodesWithAlias($errors[0]->getNodes(), 'cause'));
    }

    /** @see it('retains leaf locations when abbreviating a long conflict path') */
    public function testRetainsLeafLocationsWhenAbbreviatingALongConflictPath(): void
    {
        $schema = BuildSchema::build('type Query { child: Query, left: Int, right: Int }');

        $nesting = str_repeat('child { ', 21);
        $closing = str_repeat(' }', 21);
        $document = Parser::parse("{ {$nesting} same: left {$closing} {$nesting} same: right {$closing} }");
        $errors = DocumentValidator::validate($schema, $document, [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertCount(40, $errors[0]->getLocations());
        self::assertCount(2, self::fieldNodesWithAlias($errors[0]->getNodes(), 'same'));
    }

    /** @see it('retains small nested descriptions and conflict locations') */
    public function testRetainsSmallNestedDescriptionsAndConflictLocations(): void
    {
        $schema = BuildSchema::build('type Query { child: Query, left: Int, right: Int }');

        $nesting = str_repeat('child { ', 7);
        $closing = str_repeat(' }', 7);
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$nesting} same: left {$closing} {$nesting} same: right {$closing} }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('"left" and "right" are different fields', $errors[0]->getMessage());
        self::assertCount(16, $errors[0]->getLocations());
        self::assertCount(2, self::fieldNodesWithAlias($errors[0]->getNodes(), 'same'));
    }

    /** @see it('reports conflicts without source locations') */
    public function testReportsConflictsWithoutSourceLocations(): void
    {
        $schema = BuildSchema::build('type Query { field(value: Int): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{ field(value: 1) field(value: 2) }', ['noLocation' => true]));

        self::assertCount(1, $errors);
        self::assertSame(
            'Fields "field" conflict because they have differing arguments. Use different aliases on the fields to fetch both if this was intentional.',
            $errors[0]->getMessage(),
        );
        self::assertSame([], $errors[0]->getLocations());
    }

    /** @see it('abbreviates long names in conflict messages') */
    public function testAbbreviatesLongNamesInConflictMessages(): void
    {
        $schema = BuildSchema::build('type Query { field(value: Int): String }');

        $name = str_repeat('name', 260);
        $errors = DocumentValidator::validate($schema, Parser::parse("{ {$name}: {$name} {$name}: field }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringContainsString(str_repeat('name', 250) . '...', $errors[0]->getMessage());
        self::assertStringNotContainsString($name, $errors[0]->getMessage());
        self::assertCount(2, $errors[0]->getLocations());
        // PHP caps the complete leaf reason, while graphql-js abbreviates individual field names.
        self::assertStringContainsString(' conflict because "' . substr($name, 0, 999) . '.... Use different aliases', $errors[0]->getMessage());
    }

    /** @see it('abbreviates long lists of nested reasons') */
    public function testAbbreviatesLongListsOfNestedReasons(): void
    {
        $schema = BuildSchema::build('type Query { child: Query, left: Int, right: Int }');

        $left = [];
        $right = [];
        for ($i = 0; $i < 5; ++$i) {
            $name = "field{$i}_" . str_repeat('detail', 40);
            $left[] = "{$name}: left";
            $right[] = "{$name}: right";
        }

        $first = implode(' ', $left);
        $second = implode(' ', $right);
        $document = Parser::parse("{ child { {$first} } child { {$second} } }");
        $errors = DocumentValidator::validate($schema, $document, [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
        self::assertStringContainsString('...', $errors[0]->getMessage());
        self::assertLessThan(1200, strlen($errors[0]->getMessage()));
        self::assertCount(12, $errors[0]->getLocations());
    }

    /**
     * @see it('distinguishes value kinds, string forms, and collection order')
     *
     * @dataProvider argumentValues
     */
    public function testAcceptsIdenticalArgumentValues(string $value): void
    {
        $schema = BuildSchema::build('scalar Input type Query { field(value: Input): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse("{ field(value: {$value}) field(value: {$value}) }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertSame([], $errors);
    }

    /**
     * @see it('distinguishes value kinds, string forms, and collection order')
     *
     * @dataProvider distinctArgumentValuePairs
     */
    public function testDistinguishesArgumentValueKindsStringFormsAndCollectionOrder(string $first, string $second): void
    {
        $schema = BuildSchema::build('scalar Input type Query { field(value: Input): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse("{ field(value: {$first}) field(value: {$second}) }"), [new OverlappingFieldsCanBeMerged()]);

        self::assertCount(1, $errors);
    }

    /** @return iterable<array{string}> */
    public static function argumentValues(): iterable
    {
        foreach (self::ARGUMENT_VALUES as $value) {
            yield $value => [$value];
        }
    }

    /** @return iterable<array{string, string}> */
    public static function distinctArgumentValuePairs(): iterable
    {
        foreach (self::ARGUMENT_VALUES as $first) {
            foreach (self::ARGUMENT_VALUES as $second) {
                if ($first !== $second) {
                    yield "{$first} vs {$second}" => [$first, $second];
                }
            }
        }
    }

    /** @see it('compares nested input values with empty collections and block strings') */
    public function testComparesNestedInputValuesWithEmptyCollectionsAndBlockStrings(): void
    {
        $schema = BuildSchema::build('input SomeInput { text: String children: [SomeInput] } type Query { someField(arg: SomeInput): String }');

        $errors = DocumentValidator::validate($schema, Parser::parse('{
          someField(arg: { text: """first line
second line""", children: [{ text: "value", children: [] }, {}] })
          someField(arg: { children: [{ children: [], text: "value" }, {}], text: """first line
second line""" })
        }'), [new OverlappingFieldsCanBeMerged()]);

        // Input object fields are unordered, including inside lists.
        self::assertSame([], $errors);
    }

    /** @see it('compares object fields without changing the source AST') */
    public function testComparesObjectFieldsWithoutChangingTheSourceAst(): void
    {
        $schema = BuildSchema::build('scalar Input type Query { field(value: Input): String }');
        $document = Parser::parse('{
          field(value: { z: [{ b: 2, a: 1 }], a: true, a: false })
          field(value: { a: true, z: [{ a: 1, b: 2 }], a: false })
        }');
        $printedDocument = Printer::doPrint($document);

        $errors = DocumentValidator::validate($schema, $document, [new OverlappingFieldsCanBeMerged()]);

        // Sorting input object fields preserves the relative order of duplicate names.
        self::assertSame([], $errors);
        self::assertSame($printedDocument, Printer::doPrint($document));
    }

    /** @see it('keeps field definitions separate when a selection set is shared between types') */
    public function testKeepsFieldDefinitionsSeparateWhenASelectionSetIsSharedBetweenTypes(): void
    {
        $schema = BuildSchema::build('
          type Query { node: Union }
          union Union = First | Second
          type First { value: Int }
          type Second { value: String }
        ');
        $document = Parser::parse('
          { node { ...First ...Second } }
          fragment First on First { value }
          fragment Second on Second { value }
        ');
        $first = $document->definitions[1];
        $second = $document->definitions[2];
        self::assertInstanceOf(FragmentDefinitionNode::class, $first);
        self::assertInstanceOf(FragmentDefinitionNode::class, $second);
        $second->selectionSet = $first->selectionSet;

        $errors = DocumentValidator::validate($schema, $document, [new OverlappingFieldsCanBeMerged()]);

        self::assertSame(
            [OverlappingFieldsCanBeMerged::fieldsConflictMessage('value', 'they return conflicting types "Int" and "String"')],
            array_map(static fn (Error $error): string => $error->getMessage(), $errors)
        );
    }

    /**
     * @param array<Node>|null $nodes
     *
     * @return array<FieldNode>
     */
    private static function fieldNodesWithAlias(?array $nodes, string $alias): array
    {
        return array_filter($nodes ?? [], static fn (Node $node): bool => $node instanceof FieldNode && $node->alias !== null && $node->alias->value === $alias);
    }
}
