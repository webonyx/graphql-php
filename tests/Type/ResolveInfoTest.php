<?php declare(strict_types=1);

namespace GraphQL\Tests\Type;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Error\SyntaxError;
use GraphQL\Executor\Executor;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Tests\Type\TestClasses\CustomWithObject;
use GraphQL\Tests\Type\TestClasses\MyCustomType;
use GraphQL\Tests\Type\TestClasses\OtherCustom;
use GraphQL\Type\Definition\CustomScalarType;
use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\IntType;
use GraphQL\Type\Definition\ListOfType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\QueryPlan;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\StringType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\UnionType;
use GraphQL\Type\Schema;
use PHPUnit\Framework\TestCase;

final class ResolveInfoTest extends TestCase
{
    private const FRAGMENT_CHAIN_LEVELS = 20;
    private const BINARY_FRAGMENT_CHAIN_LEVELS = 24;
    private const ENCLOSING_TYPE_COUNT = 50;
    private const INNERMOST_SELECTION_COUNT = 2500;

    public function testGetFieldSelection(): void
    {
        $image = new ObjectType([
            'name' => 'Image',
            'fields' => [
                'url' => ['type' => Type::string()],
                'width' => ['type' => Type::int()],
                'height' => ['type' => Type::int()],
            ],
        ]);

        $article = null;

        $author = new ObjectType([
            'name' => 'Author',
            'fields' => static function () use ($image, &$article): array {
                return [
                    'id' => ['type' => Type::string()],
                    'name' => ['type' => Type::string()],
                    'pic' => [
                        'type' => $image,
                        'args' => [
                            'width' => ['type' => Type::int()],
                            'height' => ['type' => Type::int()],
                        ],
                    ],
                    'recentArticle' => ['type' => $article],
                ];
            },
        ]);

        $reply = new ObjectType([
            'name' => 'Reply',
            'fields' => [
                'author' => ['type' => $author],
                'body' => ['type' => Type::string()],
            ],
        ]);

        $article = new ObjectType([
            'name' => 'Article',
            'fields' => [
                'id' => ['type' => Type::string()],
                'isPublished' => ['type' => Type::boolean()],
                'author' => ['type' => $author],
                'title' => ['type' => Type::string()],
                'body' => ['type' => Type::string()],
                'image' => ['type' => $image],
                'replies' => ['type' => Type::listOf($reply)],
            ],
        ]);

        $doc = '
      query Test {
        article {
            author {
                name
                pic {
                    url
                    width
                }
            }
            image {
                width
                height
                ...MyImage
            }
            replies {
                body
                author {
                    id
                    name
                    pic {
                        url
                        width
                        ... on Image {
                            height
                        }
                    }
                    recentArticle {
                        id
                        title
                        body
                    }
                }
            }
        }
      }
      fragment MyImage on Image {
        url
      }
';
        $expectedDefaultSelection = [
            'author' => true,
            'image' => true,
            'replies' => true,
        ];
        $expectedDeepSelection = [
            'author' => [
                'name' => true,
                'pic' => [
                    'url' => true,
                    'width' => true,
                ],
            ],
            'image' => [
                'width' => true,
                'height' => true,
                'url' => true,
            ],
            'replies' => [
                'body' => true,
                'author' => [
                    'id' => true,
                    'name' => true,
                    'pic' => [
                        'url' => true,
                        'width' => true,
                        'height' => true,
                    ],
                    'recentArticle' => [
                        'id' => true,
                        'title' => true,
                        'body' => true,
                    ],
                ],
            ],
        ];

        $actualDefaultSelection = null;
        $actualDeepSelection = null;

        $blogQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'article' => [
                    'type' => $article,
                    'resolve' => static function (
                        $value,
                        array $args,
                        $context,
                        ResolveInfo $info
                    ) use (
                        &$actualDefaultSelection,
                        &$actualDeepSelection
                    ) {
                        $actualDefaultSelection = $info->getFieldSelection();
                        $actualDeepSelection = $info->getFieldSelection(5);

                        return null;
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $blogQuery,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertEquals(['data' => ['article' => null]], $result);
        self::assertEquals($expectedDefaultSelection, $actualDefaultSelection);
        self::assertEquals($expectedDeepSelection, $actualDeepSelection);
    }

    public function testGetFieldSelectionOnScalarTypes(): void
    {
        $query = '
            query Ping {
                ping
            }
        ';

        $pingPongQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'ping' => [
                    'type' => Type::string(),
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info): string {
                        self::assertSame([], $info->getFieldSelection());

                        return 'pong';
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $pingPongQuery,
        ]);
        $result = GraphQL::executeQuery($schema, $query)->toArray();

        self::assertSame(['data' => ['ping' => 'pong']], $result);
    }

    public function testGetFieldSelectionMergedFragments(): void
    {
        $image = new ObjectType([
            'name' => 'Image',
            'fields' => [
                'url' => ['type' => Type::string()],
                'width' => ['type' => Type::int()],
                'height' => ['type' => Type::int()],
            ],
        ]);

        $article = null;

        $author = new ObjectType([
            'name' => 'Author',
            'fields' => static function () use ($image, &$article): array {
                return [
                    'id' => ['type' => Type::string()],
                    'name' => ['type' => Type::string()],
                    'pic' => [
                        'type' => $image,
                        'args' => [
                            'width' => ['type' => Type::int()],
                            'height' => ['type' => Type::int()],
                        ],
                    ],
                    'recentArticle' => ['type' => $article],
                ];
            },
        ]);

        $reply = new ObjectType([
            'name' => 'Reply',
            'fields' => [
                'author' => ['type' => $author],
                'body' => ['type' => Type::string()],
            ],
        ]);

        $article = new ObjectType([
            'name' => 'Article',
            'fields' => [
                'id' => ['type' => Type::string()],
                'isPublished' => ['type' => Type::boolean()],
                'author' => ['type' => $author],
                'title' => ['type' => Type::string()],
                'body' => ['type' => Type::string()],
                'image' => ['type' => $image],
                'replies' => ['type' => Type::listOf($reply)],
            ],
        ]);

        $doc = '
      query Test {
        article {
            author {
                name
                pic {
                    url
                    width
                }
            }
            image {
                width
                height
                ...MyImage
            }
            ...Replies01
            ...Replies02
        }
      }
      fragment MyImage on Image {
        url
      }

      fragment Replies01 on Article {
        _replies012: replies {
            body
        }
      }
      fragment Replies02 on Article {
        _replies012: replies {
            author {
                id
                name
                pic {
                    url
                    width
                    ... on Image {
                        height
                    }
                }
                recentArticle {
                    id
                    title
                    body
                }
            }
        }
       }
';

        $expectedDeepSelection = [
            'author' => [
                'name' => true,
                'pic' => [
                    'url' => true,
                    'width' => true,
                ],
            ],
            'image' => [
                'width' => true,
                'height' => true,
                'url' => true,
            ],
            'replies' => [
                'body' => true, // this would be missing if not for the fix https://github.com/webonyx/graphql-php/pull/98
                'author' => [
                    'id' => true,
                    'name' => true,
                    'pic' => [
                        'url' => true,
                        'width' => true,
                        'height' => true,
                    ],
                    'recentArticle' => [
                        'id' => true,
                        'title' => true,
                        'body' => true,
                    ],
                ],
            ],
        ];

        $hasCalled = false;
        $actualDeepSelection = null;

        $blogQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'article' => [
                    'type' => $article,
                    'resolve' => static function (
                        $value,
                        array $args,
                        $context,
                        ResolveInfo $info
                    ) use (
                        &$hasCalled,
                        &$actualDeepSelection
                    ) {
                        $hasCalled = true;
                        $actualDeepSelection = $info->getFieldSelection(5);

                        return null;
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $blogQuery,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertTrue($hasCalled);
        self::assertEquals(['data' => ['article' => null]], $result);
        self::assertEquals($expectedDeepSelection, $actualDeepSelection);
    }

    public function testGetFieldSelectionDeepOnDuplicatedFields(): void
    {
        $level2 = new ObjectType([
            'name' => 'Level2',
            'fields' => [
                'scalar1' => ['type' => Type::int()],
                'scalar2' => ['type' => Type::int()],
            ],
        ]);
        $level1 = new ObjectType([
            'name' => 'Level1',
            'fields' => [
                'scalar1' => ['type' => Type::int()],
                'scalar2' => ['type' => Type::int()],
                'level2' => $level2,
            ],
        ]);

        $hasCalled = false;
        $actualDeepSelection = null;

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'level1' => [
                    'type' => $level1,
                    'resolve' => static function (
                        $value,
                        array $args,
                        $context,
                        ResolveInfo $info
                    ) use (
                        &$hasCalled,
                        &$actualDeepSelection
                    ) {
                        $hasCalled = true;
                        $actualDeepSelection = $info->getFieldSelection(2);

                        return null;
                    },
                ],
            ],
        ]);

        $doc = '
        query deepMerge {
          level1 {
            level2 {
              scalar1
            }
            level2 {
              scalar2
            }
            scalar1
            scalar2
          }
        }
      ';

        $expectedDeepSelection = [
            'level2' => [
                'scalar1' => true,
                'scalar2' => true,
            ],
            'scalar1' => true,
            'scalar2' => true,
        ];

        $schema = new Schema([
            'query' => $query,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertTrue($hasCalled);
        self::assertEquals(['data' => ['level1' => null]], $result);
        self::assertEquals($expectedDeepSelection, $actualDeepSelection);
    }

    public function testGetFieldSelectionWithAliases(): void
    {
        $aliasArgsNbTests = 0;

        $returnResolveInfo = function ($value, array $args, $context, ResolveInfo $info) use (&$aliasArgsNbTests) {
            $aliasArgs = $info->getFieldSelectionWithAliases(1);
            ++$aliasArgsNbTests;
            switch ($args['testName']) {
                case 'NoAlias':
                    $level2Type = $aliasArgs['level2']['level2']['type'] ?? null;
                    self::assertInstanceOf(IntType::class, $level2Type);
                    self::assertSame([
                        'level2' => [
                            'level2' => [
                                'args' => [
                                    'width' => 1,
                                    'height' => 1,
                                ],
                                'type' => $level2Type,
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'NoAliasFirst':
                    $level2Type = $aliasArgs['level2']['level2']['type'] ?? null;
                    self::assertInstanceOf(IntType::class, $level2Type);
                    self::assertSame([
                        'level2' => [
                            'level2' => [
                                'args' => [
                                    'width' => 1,
                                    'height' => 1,
                                ],
                                'type' => $level2Type,
                            ],
                            'level1000' => [
                                'args' => [
                                    'width' => 2,
                                    'height' => 20,
                                ],
                                'type' => $level2Type,
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'NoAliasLast':
                    $level2Type = $aliasArgs['level2']['level2000']['type'] ?? null;
                    self::assertInstanceOf(IntType::class, $level2Type);
                    self::assertSame([
                        'level2' => [
                            'level2000' => [
                                'args' => [
                                    'width' => 1,
                                    'height' => 1,
                                ],
                                'type' => $level2Type,
                            ],
                            'level2' => [
                                'args' => [
                                    'width' => 2,
                                    'height' => 20,
                                ],
                                'type' => $level2Type,
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'AllAliases':
                    $level2Type = $aliasArgs['level2']['level1000']['type'] ?? null;
                    self::assertInstanceOf(IntType::class, $level2Type);
                    self::assertSame([
                        'level2' => [
                            'level1000' => [
                                'args' => [
                                    'width' => 1,
                                    'height' => 1,
                                ],
                                'type' => $level2Type,
                            ],
                            'level2000' => [
                                'args' => [
                                    'width' => 2,
                                    'height' => 20,
                                ],
                                'type' => $level2Type,
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'MultiLvlSameAliasName':
                case 'WithFragments':
                    $level2Type = $aliasArgs['level2']['level3000']['type'] ?? null;
                    $level2BisType = $aliasArgs['level2bis']['level2bis']['type'] ?? null;
                    $level3Type = $aliasArgs['level2bis']['level2bis']['selectionSet']['level3']['level3000']['type'] ?? null;
                    self::assertInstanceOf(IntType::class, $level2Type);
                    self::assertInstanceOf(ObjectType::class, $level2BisType);
                    self::assertInstanceOf(IntType::class, $level3Type);
                    self::assertSame([
                        'level2' => [
                            'level3000' => [
                                'args' => [
                                    'width' => 1,
                                    'height' => 1,
                                ],
                                'type' => $level2Type,
                            ],
                            'level2' => [
                                'args' => [
                                    'width' => 3,
                                    'height' => 30,
                                ],
                                'type' => $level2Type,
                            ],
                        ],
                        'level2bis' => [
                            'level2bis' => [
                                'args' => [],
                                'type' => $level2BisType,
                                'selectionSet' => [
                                    'level3' => [
                                        'level3000' => [
                                            'args' => [
                                                'length' => 2,
                                            ],
                                            'type' => $level3Type,
                                        ],
                                        'level3' => [
                                            'args' => [
                                                'length' => 10,
                                            ],
                                            'type' => $level3Type,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'DeepestTooLowDepth':
                    $depth = 1;
                    // no break
                case 'Deepest':
                    $depth ??= 5;
                    $aliasArgs = $info->getFieldSelectionWithAliases($depth);

                    $level2BisType = $aliasArgs['level2bis']['level2Alias']['type'] ?? null;
                    $level3DeeperType = $aliasArgs['level2bis']['level2Alias']['selectionSet']['level3deeper']['level3deeper']['type'] ?? null;
                    $level4evenmoreType = $aliasArgs['level2bis']['level2Alias']['selectionSet']['level3deeper']['level3deeper']['selectionSet']['level4evenmore']['level4evenmore']['type'] ?? null;
                    $level5Type = $aliasArgs['level2bis']['level2Alias']['selectionSet']['level3deeper']['level3deeper']['selectionSet']['level4evenmore']['level4evenmore']['selectionSet']['level5']['level5']['type'] ?? null;
                    $level4Type = $aliasArgs['level2bis']['level2Alias']['selectionSet']['level3deeper']['level3deeper']['selectionSet']['level4']['level4']['type'] ?? null;

                    self::assertInstanceOf(ObjectType::class, $level2BisType);
                    // Don't test the deepest types because we don't retrieve them with a low $depth
                    if ($depth > 1) {
                        self::assertInstanceOf(ObjectType::class, $level3DeeperType);
                        self::assertInstanceOf(ObjectType::class, $level4evenmoreType);
                        self::assertInstanceOf(StringType::class, $level5Type);
                        self::assertInstanceOf(IntType::class, $level4Type);
                    }

                    self::assertSame([
                        'level2bis' => [
                            'level2Alias' => [
                                'args' => [],
                                'type' => $level2BisType,
                                'selectionSet' => [
                                    'level3deeper' => [
                                        'level3deeper' => [
                                            'args' => [],
                                            'type' => $level3DeeperType,
                                            'selectionSet' => [
                                                'level4evenmore' => [
                                                    'level4evenmore' => [
                                                        'args' => [],
                                                        'type' => $level4evenmoreType,
                                                        'selectionSet' => [
                                                            'level5' => [
                                                                'level5' => [
                                                                    'args' => [
                                                                        'crazyness' => 0.124,
                                                                    ],
                                                                    'type' => $level5Type,
                                                                ],
                                                                'lastAlias' => [
                                                                    'args' => [
                                                                        'crazyness' => 0.758,
                                                                    ],
                                                                    'type' => $level5Type,
                                                                ],
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                                'level4' => [
                                                    'level4' => [
                                                        'args' => [
                                                            'temperature' => -20,
                                                        ],
                                                        'type' => $level4Type,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                case 'WithUnion':
                    $levelUnionType = $aliasArgs['levelUnion']['levelUnion']['type'] ?? null;
                    $levelMyCustomType = $aliasArgs['levelUnion']['levelUnion']['unions']['MyCustom']['type'] ?? null;
                    $levelAType = $aliasArgs['levelUnion']['levelUnion']['unions']['MyCustom']['selectionSet']['a']['a']['type'] ?? null;
                    $levelCustomWithObjectType = $aliasArgs['levelUnion']['levelUnion']['unions']['CustomWithObject']['type'] ?? null;
                    $levelOtherCustomType = $aliasArgs['levelUnion']['levelUnion']['unions']['CustomWithObject']['selectionSet']['customB']['customB']['type'] ?? null;
                    $levelBType = $aliasArgs['levelUnion']['levelUnion']['unions']['CustomWithObject']['selectionSet']['customB']['customB']['selectionSet']['b']['b']['type'] ?? null;
                    self::assertInstanceOf(UnionType::class, $levelUnionType);
                    self::assertInstanceOf(MyCustomType::class, $levelMyCustomType);
                    self::assertInstanceOf(StringType::class, $levelAType);
                    self::assertInstanceOf(CustomWithObject::class, $levelCustomWithObjectType);
                    self::assertInstanceOf(OtherCustom::class, $levelOtherCustomType);
                    self::assertInstanceOf(StringType::class, $levelBType);
                    self::assertSame([
                        'levelUnion' => [
                            'levelUnion' => [
                                'args' => [],
                                'type' => $levelUnionType,
                                'unions' => [
                                    'MyCustom' => [
                                        'type' => $levelMyCustomType,
                                        'selectionSet' => [
                                            'a' => [
                                                'a' => [
                                                    'args' => [],
                                                    'type' => $levelAType,
                                                ],
                                            ],
                                        ],
                                    ],
                                    'CustomWithObject' => [
                                        'type' => $levelCustomWithObjectType,
                                        'selectionSet' => [
                                            'customA' => [
                                                'customA' => [
                                                    'args' => [],
                                                    'type' => $levelMyCustomType,
                                                    'selectionSet' => [
                                                        'a' => [
                                                            'a' => [
                                                                'args' => [],
                                                                'type' => $levelAType,
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                            'customB' => [
                                                'customB' => [
                                                    'args' => [],
                                                    'type' => $levelOtherCustomType,
                                                    'selectionSet' => [
                                                        'b' => [
                                                            'b' => [
                                                                'args' => [],
                                                                'type' => $levelBType,
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], $aliasArgs);
                    break;
                default:
                    $aliasArgsNbTests--;
            }
        };

        $myCustomWithObjectType = new CustomWithObject();

        // retrieve the instance from the parent type in order to not instantiate the same type twice in the same schema
        $fields = $myCustomWithObjectType->config['fields'];
        assert(is_array($fields), 'see CustomWithObject::__construct');
        $myCustomType = $fields['customA'];

        $levelUnion = new UnionType([
            'name' => 'CustomOrOther',
            'types' => [
                $myCustomType,
                $myCustomWithObjectType,
            ],
            'resolveType' => function (object $value) use ($myCustomType, $myCustomWithObjectType): ObjectType {
                $valueClass = get_class($value);
                switch ($valueClass) {
                    case MyCustomType::class: return $myCustomType;
                    case CustomWithObject::class: return $myCustomWithObjectType;
                    default: throw new Error("Can not determine type for value of class {$valueClass}.");
                }
            },
        ]);

        $level4EvenMore = new ObjectType([
            'name' => 'Level4EvenMore',
            'fields' => [
                'level5' => [
                    'type' => Type::string(),
                    'resolve' => fn (): bool => true,
                    'args' => [
                        'crazyness' => [
                            'type' => Type::float(),
                        ],
                    ],
                ],
            ],
        ]);

        $level3Deeper = new ObjectType([
            'name' => 'Level3Deeper',
            'fields' => [
                'level4' => [
                    'type' => Type::int(),
                    'resolve' => fn (): bool => true,
                    'args' => [
                        'temperature' => [
                            'type' => Type::int(),
                        ],
                    ],
                ],
                'level4evenmore' => [
                    'type' => $level4EvenMore,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $level2Bis = new ObjectType([
            'name' => 'Level2bis',
            'fields' => [
                'level3' => [
                    'type' => Type::int(),
                    'resolve' => fn (): bool => true,
                    'args' => [
                        'length' => [
                            'type' => Type::int(),
                        ],
                    ],
                ],
                'level3deeper' => [
                    'type' => $level3Deeper,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $level1 = new ObjectType([
            'name' => 'Level1',
            'fields' => [
                'level2' => [
                    'type' => Type::nonNull(Type::int()),
                    'resolve' => fn (): bool => true,
                    'args' => [
                        'width' => [
                            'type' => Type::nonNull(Type::int()),
                        ],
                        'height' => [
                            'type' => Type::int(),
                        ],
                    ],
                ],
                'level2bis' => [
                    'type' => $level2Bis,
                    'resolve' => fn (): bool => true,
                ],
                'levelUnion' => [
                    'type' => $levelUnion,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'level1' => [
                    'type' => $level1,
                    'resolve' => $returnResolveInfo,
                    'args' => [
                        'testName' => [
                            'type' => Type::string(),
                        ],
                    ],
                ],
            ],
        ]);

        $queryList = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'level1' => [
                    'type' => Type::listOf($level1),
                    'resolve' => $returnResolveInfo,
                    'args' => [
                        'testName' => [
                            'type' => Type::string(),
                        ],
                    ],
                ],
            ],
        ]);

        $result1 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              __typename
              level1(testName: "NoAlias") {
                __typename
                level2(width: 1, height: 1)
              }
            }
            GRAPHQL
        );

        $result2 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "NoAliasFirst") {
                level2(width: 1, height: 1)
                level1000: level2(width: 2, height: 20)
              }
            }
            GRAPHQL
        );

        $result3 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "NoAliasLast") {
                level2000: level2(width: 1, height: 1)
                level2(width: 2, height: 20)
              }
            }
            GRAPHQL
        );

        $result4 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "AllAliases") {
                level1000: level2(width: 1, height: 1)
                level2000: level2(width: 2, height: 20)
              }
            }
            GRAPHQL
        );

        $result5 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "MultiLvlSameAliasName") {
                level3000: level2(width: 1, height: 1)
                level2(width: 3, height: 30)
                level2bis {
                    level3000: level3(length: 2)
                    level3(length: 10)
                }
              }
            }
            GRAPHQL
        );

        $result6 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "WithFragments") {
                ... on Level1 {
                  level3000: level2(width: 1, height: 1)
                  level2(width: 3, height: 30)
                }
                level2bis {
                  ...level3Frag
                }
              }
            }

            fragment level3Frag on Level2bis {
              level3000: level3(length: 2)
              level3(length: 10)
            }
            GRAPHQL
        );

        $result7 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1(testName: "DeepestTooLowDepth") {
                level2Alias: level2bis {
                  level3deeper {
                    level4evenmore {
                      level5(crazyness: 0.124)
                      lastAlias: level5(crazyness: 0.758)
                    }
                    level4(temperature: -20)
                  }
                }
              }
            }
            GRAPHQL
        );

        $result8 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            {
              level1(testName: "Deepest") {
                level2Alias: level2bis {
                  level3deeper {
                    level4evenmore {
                      level5(crazyness: 0.124)
                      lastAlias: level5(crazyness: 0.758)
                    }
                    level4(temperature: -20)
                  }
                }
              }
            }
            GRAPHQL
        );

        $result9 = GraphQL::executeQuery(
            new Schema(['query' => $queryList]),
            <<<GRAPHQL
            {
              level1(testName: "NoAliasFirst") {
                level2(width: 1, height: 1)
                level1000: level2(width: 2, height: 20)
              }
            }
            GRAPHQL
        );

        $result10 = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            {
              level1(testName: "WithUnion") {
                levelUnion {
                  ...on MyCustom {
                    a
                  }
                  ...on CustomWithObject {
                    customA {
                      a
                    }
                    customB {
                      b
                    }
                  }
                }
              }
            }
            GRAPHQL
        );

        self::assertEmpty($result1->errors, 'Query NoAlias should have no errors');
        self::assertEmpty($result2->errors, 'Query NoAliasFirst should have no errors');
        self::assertEmpty($result3->errors, 'Query NoAliasLast should have no errors');
        self::assertEmpty($result4->errors, 'Query AllAliases should have no errors');
        self::assertEmpty($result5->errors, 'Query MultiLvlSameAliasName should have no errors');
        self::assertEmpty($result6->errors, 'Query WithFragments should have no errors');
        self::assertSame('Failed asserting that two arrays are identical.', $result7->errors[0]->getMessage(), 'Query DeepestTooLowDepth should have failed');
        self::assertEmpty($result8->errors, 'Query Deepest should have no errors');
        self::assertEmpty($result9->errors, 'Query With ListOf type should have no errors');
        self::assertEmpty($result10->errors, 'Query With Union type should have no errors');
    }

    /** @dataProvider providerGetFieldSelectionWithAliasesMergedSelections */
    public function testGetFieldSelectionWithAliasesMergedSelections(string $document, bool $recursiveType): void
    {
        $post = new ObjectType([
            'name' => 'Post',
            'fields' => [
                'id' => Type::id(),
                'text' => Type::string(),
            ],
        ]);

        if ($recursiveType) {
            $post->config['fields'] = [
                'id' => Type::id(),
                'text' => Type::string(),
                'related' => $post,
            ];
        }

        $user = new ObjectType([
            'name' => 'User',
            'fields' => [
                'name' => Type::string(),
                'posts' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull($post))),
                    'args' => [
                        'limit' => Type::int(),
                        'ids' => Type::listOf(Type::int()),
                    ],
                ],
            ],
        ]);

        $selection = null;
        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'user' => [
                    'type' => $user,
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$selection) {
                        $selection = $info->getFieldSelectionWithAliases(1);

                        return null;
                    },
                ],
            ],
        ]);

        $result = GraphQL::executeQuery(new Schema(['query' => $query]), $document);

        self::assertSame([], $result->errors);
        self::assertIsArray($selection);
        self::assertSame($post, $selection['posts']['recent']['type']);
        self::assertSame(Type::string(), $selection['name']['name']['type']);
        self::assertSame(['limit' => 2, 'ids' => [1, 2]], $selection['posts']['recent']['args']);
        self::assertEquals([
            'name' => [
                'name' => ['args' => [], 'type' => Type::string()],
            ],
            'posts' => [
                'recent' => [
                    'args' => ['limit' => 2, 'ids' => [1, 2]],
                    'type' => $post,
                    'selectionSet' => [
                        'id' => [
                            'id' => ['args' => [], 'type' => Type::id()],
                        ],
                        'text' => [
                            'text' => ['args' => [], 'type' => Type::string()],
                        ],
                    ],
                ],
            ],
        ], $selection);
    }

    /** @return \Generator<string, array{string, bool}> */
    public static function providerGetFieldSelectionWithAliasesMergedSelections(): \Generator
    {
        $first = 'name recent: posts(limit: 2, ids: [1, 2]) { id }';
        $second = 'name recent: posts(limit: 2, ids: [1, 2]) { text }';

        $documents = [
            'named fragment after field' => <<<GRAPHQL
            { user { {$first} ...Posts } }
            fragment Posts on User { {$second} }
            GRAPHQL,
            'named fragment before field' => <<<GRAPHQL
            { user { ...Posts {$second} } }
            fragment Posts on User { {$first} }
            GRAPHQL,
            'inline fragment after field' => <<<GRAPHQL
            { user { {$first} ... on User { {$second} } } }
            GRAPHQL,
            'inline fragment before field' => <<<GRAPHQL
            { user { ... on User { {$first} } {$second} } }
            GRAPHQL,
            'duplicate root field nodes' => <<<GRAPHQL
            { user { {$first} } user { {$second} } }
            GRAPHQL,
            'duplicate nested field nodes' => <<<GRAPHQL
            { user { {$first} {$second} } }
            GRAPHQL,
        ];

        foreach ($documents as $name => $document) {
            yield $name => [$document, false];
            yield "{$name} with recursive type" => [$document, true];
        }
    }

    public function testPathAndUnaliasedPath(): void
    {
        $resolveInfo = new ObjectType([
            'name' => 'ResolveInfo',
            'fields' => [
                'path' => Type::listOf(Type::id()),
                'unaliasedPath' => Type::listOf(Type::id()),
            ],
        ]);

        $returnResolveInfo = static fn ($value, array $args, $context, ResolveInfo $info): ResolveInfo => $info;
        $level2 = new ObjectType([
            'name' => 'Level2',
            'fields' => [
                'info1' => [
                    'type' => $resolveInfo,
                    'resolve' => $returnResolveInfo,
                ],
                'info2' => [
                    'type' => $resolveInfo,
                    'resolve' => $returnResolveInfo,
                ],
            ],
        ]);

        $level1 = new ObjectType([
            'name' => 'Level1',
            'fields' => [
                'level2' => [
                    'type' => $level2,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'level1' => [
                    'type' => $level1,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $result = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1 {
                level2 {
                  info1 {
                    path
                    unaliasedPath
                  }
                }
                level1000: level2 {
                  info2 {
                    path
                    unaliasedPath
                  }
                }
              }
            }
            GRAPHQL
        )->toArray();

        self::assertSame([
            'data' => [
                'level1' => [
                    'level2' => [
                        'info1' => [
                            'path' => ['level1', 'level2', 'info1'],
                            'unaliasedPath' => ['level1', 'level2', 'info1'],
                        ],
                    ],
                    'level1000' => [
                        'info2' => [
                            'path' => ['level1', 'level1000', 'info2'],
                            'unaliasedPath' => ['level1', 'level2', 'info2'],
                        ],
                    ],
                ],
            ],
        ], $result);
    }

    public function testPathAndUnaliasedPathForList(): void
    {
        $resolveInfo = new ObjectType([
            'name' => 'ResolveInfo',
            'fields' => [
                'path' => Type::listOf(Type::id()),
                'unaliasedPath' => Type::listOf(Type::id()),
            ],
        ]);

        $returnResolveInfo = static fn ($value, array $args, $context, ResolveInfo $info): ResolveInfo => $info;
        $level2 = new ObjectType([
            'name' => 'level2',
            'fields' => [
                'info1' => [
                    'type' => $resolveInfo,
                    'resolve' => $returnResolveInfo,
                ],
                'info2' => [
                    'type' => $resolveInfo,
                    'resolve' => $returnResolveInfo,
                ],
            ],
        ]);

        $level1 = new ObjectType([
            'name' => 'Level1',
            'fields' => [
                'level2' => [
                    'type' => ListOfType::listOf($level2),
                    'resolve' => fn (): array => ['a', 'b', 'c'],
                ],
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'level1' => [
                    'type' => $level1,
                    'resolve' => fn (): bool => true,
                ],
            ],
        ]);

        $result = GraphQL::executeQuery(
            new Schema(['query' => $query]),
            <<<GRAPHQL
            query {
              level1 {
                level2 {
                  info1 {
                    path
                    unaliasedPath
                  }
                }
                level1000: level2 {
                  info2 {
                    path
                    unaliasedPath
                  }
                }
              }
            }
            GRAPHQL
        )->toArray();

        self::assertSame([
            'data' => [
                'level1' => [
                    'level2' => [
                        [
                            'info1' => [
                                'path' => ['level1', 'level2', '0', 'info1'],
                                'unaliasedPath' => ['level1', 'level2', '0', 'info1'],
                            ],
                        ],
                        [
                            'info1' => [
                                'path' => ['level1', 'level2', '1', 'info1'],
                                'unaliasedPath' => ['level1', 'level2', '1', 'info1'],
                            ],
                        ],
                        [
                            'info1' => [
                                'path' => ['level1', 'level2', '2', 'info1'],
                                'unaliasedPath' => ['level1', 'level2', '2', 'info1'],
                            ],
                        ],
                    ],
                    'level1000' => [
                        [
                            'info2' => [
                                'path' => ['level1', 'level1000', '0', 'info2'],
                                'unaliasedPath' => ['level1', 'level2', '0', 'info2'],
                            ],
                        ],
                        [
                            'info2' => [
                                'path' => ['level1', 'level1000', '1', 'info2'],
                                'unaliasedPath' => ['level1', 'level2', '1', 'info2'],
                            ],
                        ],
                        [
                            'info2' => [
                                'path' => ['level1', 'level1000', '2', 'info2'],
                                'unaliasedPath' => ['level1', 'level2', '2', 'info2'],
                            ],
                        ],
                    ],
                ],
            ],
        ], $result);
    }

    public function testResolverSeesVariablesAsProvidedByTheClient(): void
    {
        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'field' => [
                        'type' => Type::string(),
                        'args' => [
                            'color' => ['type' => new EnumType([
                                'name' => 'Color',
                                'values' => ['RED' => ['value' => 'internal-red']],
                            ])],
                            'omitted' => ['type' => Type::string()],
                        ],
                        'resolve' => static function ($_, array $args, $__, ResolveInfo $info) use (&$seen): ?string {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute(
            $schema,
            Parser::parse('query ($color: Color, $omitted: String) { field(color: $color, omitted: $omitted) }'),
            null,
            null,
            ['color' => 'RED']
        );

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertSame(['color' => 'RED'], $seen->rawVariableValues);
        self::assertSame(['color' => 'internal-red'], $seen->variableValues);
    }

    /**
     * @param array<string, mixed> $expectedFieldSelection
     * @param array<int, string> $expectedFieldSelectionWithAliasesKeys
     * @param array<int, string> $expectedReferencedFields
     *
     * @dataProvider nestedFragmentChains
     */
    public function testLookAheadExpandsEachFragmentOncePerSelection(
        string $document,
        array $expectedFieldSelection,
        array $expectedFieldSelectionWithAliasesKeys,
        array $expectedReferencedFields
    ): void {
        $node = null;
        $node = new ObjectType([
            'name' => 'Node',
            'fields' => static function () use (&$node): array {
                return [
                    'leaf' => ['type' => Type::string()],
                    'a' => ['type' => $node],
                ];
            },
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $node,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse($document));

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertSame($expectedFieldSelection, $seen->getFieldSelection(1));
        self::assertSame($expectedFieldSelectionWithAliasesKeys, array_keys($seen->getFieldSelectionWithAliases(self::FRAGMENT_CHAIN_LEVELS)));
        self::assertSame($expectedReferencedFields, $seen->lookAhead()->getReferencedFields());
        self::assertArrayHasKey('leaf', $seen->getFieldSelection(self::FRAGMENT_CHAIN_LEVELS));
    }

    /**
     * @return iterable<array{
     *     document: string,
     *     expectedFieldSelection: array<string, mixed>,
     *     expectedFieldSelectionWithAliasesKeys: array<int, string>,
     *     expectedReferencedFields: array<int, string>,
     * }>
     */
    public static function nestedFragmentChains(): iterable
    {
        yield 'each fragment spreads the previous one twice' => [
            'document' => self::fragmentChain('...F%1$d ...F%1$d', self::FRAGMENT_CHAIN_LEVELS),
            'expectedFieldSelection' => ['leaf' => true],
            'expectedFieldSelectionWithAliasesKeys' => ['leaf'],
            'expectedReferencedFields' => ['leaf'],
        ];
        yield 'each fragment selects the previous one twice in the same field' => [
            'document' => self::fragmentChain('a { ...F%1$d } a { ...F%1$d } leaf', self::FRAGMENT_CHAIN_LEVELS),
            'expectedFieldSelection' => ['a' => ['a' => true, 'leaf' => true], 'leaf' => true],
            'expectedFieldSelectionWithAliasesKeys' => ['a', 'leaf'],
            'expectedReferencedFields' => ['a', 'leaf'],
        ];
    }

    private static function fragmentChain(string $fragmentBody, int $levels): string
    {
        $document = "{ root { ...F{$levels} } }\nfragment F0 on Node { leaf }\n";
        foreach (range(1, $levels) as $level) {
            $body = sprintf($fragmentBody, $level - 1);
            $document .= "fragment F{$level} on Node { {$body} }\n";
        }

        return $document;
    }

    /** @dataProvider leafAndSubtreeOfOneFieldName */
    public function testGetFieldSelectionKeepsSubtreeOverLeafOfSameFieldName(string $document): void
    {
        $nested = new ObjectType([
            'name' => 'Nested',
            'fields' => ['z' => Type::string()],
        ]);
        $withLeaf = new ObjectType([
            'name' => 'WithLeaf',
            'fields' => ['x' => Type::string()],
        ]);
        $withSubtree = new ObjectType([
            'name' => 'WithSubtree',
            'fields' => ['x' => $nested],
        ]);

        $fieldSelection = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => new UnionType([
                            'name' => 'LeafOrSubtree',
                            'types' => [$withLeaf, $withSubtree],
                        ]),
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$fieldSelection) {
                            $fieldSelection = $info->getFieldSelection(2);

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        GraphQL::executeQuery($schema, $document);

        self::assertSame(['x' => ['z' => true]], $fieldSelection);
    }

    /** @return iterable<array{string}> */
    public static function leafAndSubtreeOfOneFieldName(): iterable
    {
        yield 'leaf first' => ['{ root { ... on WithLeaf { x } ... on WithSubtree { y: x { z } } } }'];
        yield 'subtree first' => ['{ root { ... on WithSubtree { y: x { z } } ... on WithLeaf { x } } }'];
    }

    /**
     * @param array<string, mixed> $expectedFieldSelection
     *
     * @dataProvider directFieldsAndSpreadsOfOneFieldName
     */
    public function testGetFieldSelectionKeepsSubtreeOverDirectLeafOfSameFieldName(string $document, array $expectedFieldSelection): void
    {
        $nested = new ObjectType([
            'name' => 'Nested',
            'fields' => ['z' => Type::string()],
        ]);
        $withDummy = new InterfaceType([
            'name' => 'WithDummy',
            'fields' => ['dummy' => Type::string()],
        ]);
        $queried = new ObjectType([
            'name' => 'Queried',
            'interfaces' => [$withDummy],
            'fields' => [
                'dummy' => Type::string(),
                'leafHere' => Type::string(),
                'subtreeHere' => $nested,
            ],
        ]);
        $other = new ObjectType([
            'name' => 'Other',
            'interfaces' => [$withDummy],
            'fields' => [
                'dummy' => Type::string(),
                'leafHere' => $nested,
                'subtreeHere' => Type::string(),
            ],
        ]);

        $fieldSelection = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $queried,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$fieldSelection) {
                            $fieldSelection = $info->getFieldSelection(1);

                            return null;
                        },
                    ],
                ],
            ]),
            'types' => [$other],
        ]);

        $result = GraphQL::executeQuery($schema, $document);

        self::assertSame(['data' => ['root' => null]], $result->toArray());
        self::assertSame($expectedFieldSelection, $fieldSelection);
    }

    /** @return iterable<string, array{document: string, expectedFieldSelection: array<string, mixed>}> */
    public static function directFieldsAndSpreadsOfOneFieldName(): iterable
    {
        yield 'direct leaf after a spread subtree' => [
            'document' => '{ root { ...OtherFields leafHere } } fragment OtherFields on WithDummy { ... on Other { y: leafHere { z } } }',
            'expectedFieldSelection' => ['leafHere' => ['z' => true]],
        ];
        yield 'direct subtree after a spread leaf' => [
            'document' => '{ root { ...OtherFields subtreeHere { z } } } fragment OtherFields on WithDummy { ... on Other { y: subtreeHere } }',
            'expectedFieldSelection' => ['subtreeHere' => ['z' => true]],
        ];
    }

    /**
     * @param array<string, mixed> $expectedArguments
     *
     * @dataProvider argumentsOfExclusiveTypes
     */
    public function testGetFieldSelectionWithAliasesKeepsArgumentsOfTheFirstExclusiveType(string $document, array $expectedArguments): void
    {
        $withDummy = new InterfaceType([
            'name' => 'WithDummy',
            'fields' => ['dummy' => Type::string()],
        ]);
        $withBoolean = new ObjectType([
            'name' => 'WithBoolean',
            'interfaces' => [$withDummy],
            'fields' => [
                'dummy' => Type::string(),
                'x' => [
                    'type' => Type::string(),
                    'args' => ['a' => Type::boolean()],
                ],
            ],
        ]);
        $withList = new ObjectType([
            'name' => 'WithList',
            'interfaces' => [$withDummy],
            'fields' => [
                'dummy' => Type::string(),
                'x' => [
                    'type' => Type::string(),
                    'args' => ['a' => Type::listOf(Type::int())],
                ],
            ],
        ]);

        $fieldSelection = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $withDummy,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$fieldSelection) {
                            $fieldSelection = $info->getFieldSelectionWithAliases();

                            return null;
                        },
                    ],
                ],
            ]),
            'types' => [$withBoolean, $withList],
        ]);

        $result = GraphQL::executeQuery($schema, $document);

        self::assertSame(['data' => ['root' => null]], $result->toArray());
        self::assertIsArray($fieldSelection);
        self::assertSame($expectedArguments, $fieldSelection['x']['x']['args']);
    }

    /** @return iterable<string, array{document: string, expectedArguments: array<string, mixed>}> */
    public static function argumentsOfExclusiveTypes(): iterable
    {
        yield 'boolean true before a list' => [
            'document' => '{ root { ... on WithBoolean { x(a: true) } ... on WithList { x(a: [1]) } } }',
            'expectedArguments' => ['a' => true],
        ];
        yield 'null before a list' => [
            'document' => '{ root { ... on WithBoolean { x(a: null) } ... on WithList { x(a: [1]) } } }',
            'expectedArguments' => ['a' => null],
        ];
    }

    /**
     * @param callable(ResolveInfo): mixed $lookAhead
     *
     * @dataProvider lookAheadsOnExponentialSelections
     */
    public function testLookAheadThrowsPastMaxFields(callable $lookAhead, string $document): void
    {
        $seen = self::resolveInfoForBinaryNode($document);

        $this->expectLookAheadLimitError();
        $lookAhead($seen);
    }

    /** @return iterable<array{callable(ResolveInfo): mixed, string}> */
    public static function lookAheadsOnExponentialSelections(): iterable
    {
        $lookAheads = [
            'getFieldSelection' => static fn (ResolveInfo $info): array => $info->getFieldSelection(100),
            'getFieldSelectionWithAliases' => static fn (ResolveInfo $info): array => $info->getFieldSelectionWithAliases(100),
            'lookAhead' => static fn (ResolveInfo $info): QueryPlan => $info->lookAhead(),
        ];
        $documents = [
            'fragment spread twice' => self::binaryFragmentChain('{ root { ...F%1$d ...F%1$d } }', 'a { ...F%1$d } b { ...F%1$d }', 'a { ...F%1$d } b { ...F%1$d }', self::BINARY_FRAGMENT_CHAIN_LEVELS),
            'twin fragments' => self::binaryFragmentChain('{ root { ...F%1$d ...G%1$d } }', 'a { ...F%1$d } b { ...F%1$d }', 'a { ...G%1$d ...F%1$d } b { ...G%1$d }', self::BINARY_FRAGMENT_CHAIN_LEVELS),
        ];

        foreach ($lookAheads as $lookAheadName => $lookAhead) {
            foreach ($documents as $documentName => $document) {
                yield "{$lookAheadName} on {$documentName}" => [$lookAhead, $document];
            }
        }
    }

    private const BINARY_FRAGMENT_CHAIN_LEVELS_ABOVE_DEFAULT_LIMIT = 16;

    /**
     * @param callable(ResolveInfo): mixed $lookAhead
     *
     * @dataProvider lookAheadsOnTheDeepestSelection
     */
    public function testLookAheadRejectsASelectionAboveTheDefaultLimit(callable $lookAhead): void
    {
        $seen = self::resolveInfoForBinaryNode(self::binaryNodeChainAboveDefaultLimit());

        $this->expectLookAheadLimitError();
        $lookAhead($seen);
    }

    /**
     * @param callable(ResolveInfo): mixed $lookAhead
     *
     * @dataProvider lookAheadsOnTheDeepestSelection
     */
    public function testMaxLookAheadFieldsOptionLetsALookAheadPassTheDefaultLimit(callable $lookAhead): void
    {
        $seen = self::resolveInfoForBinaryNode(self::binaryNodeChainAboveDefaultLimit(), ['maxLookAheadFields' => 10 * ResolveInfo::MAX_LOOK_AHEAD_FIELDS]);

        self::assertNotNull($lookAhead($seen));
    }

    /**
     * @param callable(ResolveInfo): mixed $lookAhead
     *
     * @dataProvider lookAheadsOnTheDeepestSelection
     */
    public function testMaxLookAheadFieldsOptionCanLowerTheLimit(callable $lookAhead): void
    {
        $seen = self::resolveInfoForBinaryNode('{ root { a { a { b { leaf } } } } }', ['maxLookAheadFields' => 3]);

        $this->expectException(Error::class);
        $this->expectExceptionMessage('Look-ahead exceeded the maximum number of fields: 3.');
        $lookAhead($seen);
    }

    /** @return iterable<array{callable(ResolveInfo): mixed}> */
    public static function lookAheadsOnTheDeepestSelection(): iterable
    {
        yield 'getFieldSelection' => [static fn (ResolveInfo $info): array => $info->getFieldSelection(100)];
        yield 'getFieldSelectionWithAliases' => [static fn (ResolveInfo $info): array => $info->getFieldSelectionWithAliases(100)];
        yield 'lookAhead' => [static fn (ResolveInfo $info): QueryPlan => $info->lookAhead()];
    }

    private static function binaryNodeChainAboveDefaultLimit(): string
    {
        return self::binaryFragmentChain('{ root { ...F%1$d } }', 'a { ...F%1$d } b { ...F%1$d }', 'leaf', self::BINARY_FRAGMENT_CHAIN_LEVELS_ABOVE_DEFAULT_LIMIT);
    }

    /**
     * @param callable(ResolveInfo): mixed $lookAhead
     *
     * @dataProvider lookAheadsTwoLevelsDeep
     */
    public function testLookAheadCountsEachUseOfASharedSelection(callable $lookAhead): void
    {
        $wide = new ObjectType([
            'name' => 'Wide',
            'fields' => self::fieldsOfType(Type::string(), 400),
        ]);
        $wrapper = new ObjectType([
            'name' => 'Wrapper',
            'fields' => ['wide' => ['type' => $wide]],
        ]);
        $holder = new ObjectType([
            'name' => 'Holder',
            'fields' => self::fieldsOfType($wrapper, 400),
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $holder,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        $sharingFields = self::numbered('s%1$d { ...WideFields }', 0, 399);
        $wideFields = self::numbered('s%1$d', 0, 399);
        Executor::execute($schema, Parser::parse("{ root { {$sharingFields} } } fragment WideFields on Wrapper { wide { {$wideFields} } }"));
        self::assertInstanceOf(ResolveInfo::class, $seen);

        $this->expectLookAheadLimitError();
        $lookAhead($seen);
    }

    /** @return iterable<array{callable(ResolveInfo): mixed}> */
    public static function lookAheadsTwoLevelsDeep(): iterable
    {
        yield 'getFieldSelection' => [static fn (ResolveInfo $info): array => $info->getFieldSelection(2)];
        yield 'getFieldSelectionWithAliases' => [static fn (ResolveInfo $info): array => $info->getFieldSelectionWithAliases(2)];
        yield 'lookAhead' => [static fn (ResolveInfo $info): QueryPlan => $info->lookAhead()];
    }

    public function testGetFieldSelectionWithAliasesMergesAFieldAliasedArgsIntoAUnionMember(): void
    {
        $foo = new ObjectType([
            'name' => 'Foo',
            'fields' => [
                'x' => ['type' => Type::string()],
                'Foo' => ['type' => Type::string()],
            ],
        ]);
        $bar = new ObjectType([
            'name' => 'Bar',
            'fields' => ['y' => ['type' => Type::string()]],
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => new UnionType(['name' => 'FooOrBar', 'types' => [$foo, $bar]]),
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse('{ root { ... on Foo { x } ...AliasedArgs } } fragment AliasedArgs on Foo { args: Foo }'));

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertSame(['type', 'selectionSet', 'args'], array_keys($seen->getFieldSelectionWithAliases(2)['Foo']));
    }

    public function testGetFieldSelectionWithAliasesCountsAFieldAliasedArgsInAReusedUnionMember(): void
    {
        $aliases = self::numbered('x%1$d: x', 1, 400);
        $unionAliases = self::numbered('u%1$d: union { ...Members }', 1, 400);
        $seen = self::resolveInfoForUnionWithSelfField("{ root { {$unionAliases} } }
            fragment Members on FooOrBar { ... on Foo { x } ...AliasedArgs }
            fragment AliasedArgs on Foo { args: Foo { {$aliases} } }");

        $this->expectLookAheadLimitError();
        $seen->getFieldSelectionWithAliases(3);
    }

    public function testGetFieldSelectionWithAliasesCountsAFieldAliasedArgsBelowAFieldAliasedSelectionSetInAReusedUnionMember(): void
    {
        $aliases = self::numbered('x%1$d: x', 1, 400);
        $unionAliases = self::numbered('u%1$d: union { ...Members }', 1, 400);
        $seen = self::resolveInfoForUnionWithSelfField("{ root { {$unionAliases} } }
            fragment Members on FooOrBar { ... on Foo { x } ...AliasedSelectionSet }
            fragment AliasedSelectionSet on Foo { selectionSet: Foo { args: Foo { {$aliases} } } }");

        $this->expectLookAheadLimitError();
        $seen->getFieldSelectionWithAliases(3);
    }

    public function testGetFieldSelectionWithAliasesMergesSubfieldsOfAFieldAliasedArgsInAUnionMember(): void
    {
        $seen = self::resolveInfoForUnionWithSelfField('{ root { union { ... on Foo { x } ...First ...Second } } }
            fragment First on Foo { args: Foo { x } }
            fragment Second on Foo { args: Foo { Foo { x } } }');

        $union = $seen->getFieldSelectionWithAliases(3)['union']['union'];
        self::assertSame(['x', 'Foo'], array_keys($union['unions']['Foo']['args']['selectionSet']));
    }

    public function testGetFieldSelectionWithAliasesMergesSubfieldsOfAFieldNamedArgsInAUnionMember(): void
    {
        $sub = new ObjectType([
            'name' => 'Sub',
            'fields' => [
                'p' => ['type' => Type::string()],
                'q' => ['type' => Type::string()],
            ],
        ]);
        $member = new ObjectType([
            'name' => 'Member',
            'fields' => ['args' => ['type' => $sub]],
        ]);
        $holder = new ObjectType([
            'name' => 'Holder',
            'fields' => ['u' => ['type' => new UnionType(['name' => 'Members', 'types' => [$member]])]],
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $holder,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse('{ root { ...First ...Second } }
            fragment First on Holder { u { ... on Member { args { p } } } }
            fragment Second on Holder { u { ... on Member { args { q } } } }'));

        self::assertInstanceOf(ResolveInfo::class, $seen);
        $member = $seen->getFieldSelectionWithAliases(3)['u']['u']['unions']['Member'];
        self::assertSame(['p', 'q'], array_keys($member['selectionSet']['args']['args']['selectionSet']));
    }

    public function testGetFieldSelectionWithAliasesCountsSpreadsOfEmptyFragments(): void
    {
        $chain = self::binaryFragmentChain('{ root { ...F%1$d } }', '...Empties a { ...F%1$d }', 'leaf', 400);
        $empties = str_repeat('...Empty ', 400);
        $seen = self::resolveInfoForBinaryNode("{$chain}fragment Empties on BinaryNode { {$empties} }\nfragment Empty on BinaryNode { __typename }");

        $this->expectLookAheadLimitError();
        $seen->getFieldSelectionWithAliases(400);
    }

    public function testGetFieldSelectionWithAliasesCoercesTheArgumentsOfEachFieldOnce(): void
    {
        $coercions = 0;
        $counted = new CustomScalarType([
            'name' => 'Counted',
            'serialize' => static fn ($value) => $value,
            'parseValue' => static fn ($value) => $value,
            'parseLiteral' => static function () use (&$coercions): int {
                ++$coercions;

                return $coercions;
            },
        ]);
        $node = null;
        $node = new ObjectType([
            'name' => 'BinaryNode',
            'fields' => static function () use (&$node, $counted): array {
                return [
                    'leaf' => ['type' => Type::string()],
                    'a' => ['type' => $node],
                    'f' => [
                        'type' => Type::string(),
                        'args' => ['arg' => $counted],
                    ],
                ];
            },
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $node,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        $chain = self::binaryFragmentChain('{ root { ...F%1$d } }', '...WithArgument a { ...F%1$d }', 'leaf', 20);
        Executor::execute($schema, Parser::parse("{$chain}fragment WithArgument on BinaryNode { f(arg: 1) }"));
        self::assertInstanceOf(ResolveInfo::class, $seen);

        $seen->getFieldSelectionWithAliases(20);
        self::assertSame(1, $coercions);
    }

    public function testLookAheadAcceptsDeepSelectionsWithoutFragments(): void
    {
        $seen = self::resolveInfoForBinaryNode('{ root { ' . self::binaryTree(11) . ' } }');

        self::assertSame(['leaf', 'a', 'b'], array_keys($seen->getFieldSelection(30)));
        self::assertSame(['leaf', 'a', 'b'], array_keys($seen->getFieldSelectionWithAliases(30)));
        self::assertSame(['leaf', 'a', 'b'], $seen->lookAhead()->subFields('BinaryNode'));
    }

    public function testLookAheadListsReferencedFieldsInDocumentOrder(): void
    {
        $queryPlan = self::resolveInfoForBinaryNode('{ root { a { leaf } ...B } } fragment B on BinaryNode { b }')->lookAhead();

        self::assertSame(['a', 'leaf', 'b'], $queryPlan->subFields('BinaryNode'));
        self::assertSame(['a', 'leaf', 'b'], $queryPlan->getReferencedFields());
        self::assertSame(['BinaryNode'], $queryPlan->getReferencedTypes());
    }

    public function testLookAheadListsFieldsOfAnInterfaceFragmentInDocumentOrder(): void
    {
        $item = null;
        $node = new InterfaceType([
            'name' => 'Node',
            'fields' => static function () use (&$item): array {
                return [
                    'leaf' => ['type' => Type::string()],
                    'child' => ['type' => $item],
                ];
            },
        ]);
        $item = new ObjectType([
            'name' => 'Item',
            'interfaces' => [$node],
            'fields' => static function () use (&$item): array {
                return [
                    'leaf' => ['type' => Type::string()],
                    'child' => ['type' => $item],
                    'name' => ['type' => Type::string()],
                ];
            },
        ]);

        $queryPlan = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $item,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$queryPlan) {
                            $queryPlan = $info->lookAhead();

                            return null;
                        },
                    ],
                ],
            ]),
            'types' => [$item],
        ]);

        Executor::execute($schema, Parser::parse('{ root { name ...ChildLeaf } } fragment ChildLeaf on Node { child { leaf } }'));

        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame(['name', 'child', 'leaf'], $queryPlan->subFields('Item'));
        self::assertSame(['name', 'child', 'leaf'], $queryPlan->getReferencedFields());
        self::assertSame(['Item', 'Node'], $queryPlan->getReferencedTypes());
    }

    public function testLookAheadListsFieldsOfAReusedFragmentUnderEachEnclosingType(): void
    {
        $node = new InterfaceType([
            'name' => 'Node',
            'fields' => [
                'name' => ['type' => Type::string()],
                'label' => ['type' => Type::string()],
            ],
        ]);
        $union = null;
        $item = new ObjectType([
            'name' => 'Item',
            'interfaces' => [$node],
            'fields' => static function () use (&$union, $node): array {
                return [
                    'name' => ['type' => Type::string()],
                    'label' => ['type' => Type::string()],
                    'node' => ['type' => $node],
                    'union' => ['type' => $union],
                ];
            },
        ]);
        $union = new UnionType(['name' => 'ItemUnion', 'types' => [$item]]);

        $queryPlan = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $item,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$queryPlan) {
                            $queryPlan = $info->lookAhead();

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse('{ root { node { ...Named } union { ...Named } ... on Node { ...Named label } } } fragment Named on Node { name }'));

        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame(['name', 'label'], $queryPlan->subFields('Node'));
        self::assertSame(['name'], $queryPlan->subFields('ItemUnion'));
        self::assertSame(['node', 'union', 'name', 'label'], $queryPlan->subFields('Item'));
    }

    /** @dataProvider selectionsInsideManyEnclosingTypes */
    public function testLookAheadCountsTheTypesEnclosingAFragment(string $innermostSelection): void
    {
        $seen = self::resolveInfoInsideManyEnclosingTypes($innermostSelection);

        $this->expectLookAheadLimitError();
        $seen->lookAhead();
    }

    public function testLookAheadKeepsTheTypesEnclosingFragmentsThatAddNoType(): void
    {
        $sameTypeFragments = str_repeat('... { __typename } ', self::INNERMOST_SELECTION_COUNT);
        $emptySpreads = str_repeat('...Typename ', self::INNERMOST_SELECTION_COUNT);
        $seen = self::resolveInfoInsideManyEnclosingTypes("{$sameTypeFragments} {$emptySpreads} ... { id }", 'fragment Typename on Node { __typename }');

        self::assertSame(['id'], $seen->lookAhead()->subFields('T0'));
    }

    /**
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws SyntaxError
     */
    private static function resolveInfoInsideManyEnclosingTypes(string $innermostSelection, string $fragments = ''): ResolveInfo
    {
        $node = new InterfaceType([
            'name' => 'Node',
            'fields' => ['id' => ['type' => Type::string()]],
        ]);
        $implementors = array_map(
            static fn (int $index): ObjectType => new ObjectType([
                'name' => "T{$index}",
                'interfaces' => [$node],
                'fields' => ['id' => ['type' => Type::string()]],
            ]),
            range(0, self::ENCLOSING_TYPE_COUNT - 1)
        );

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $node,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
            'types' => $implementors,
        ]);

        $opening = self::numbered('... on Node { ... on T%1$d {', 0, self::ENCLOSING_TYPE_COUNT - 1);
        $closing = str_repeat(' } }', self::ENCLOSING_TYPE_COUNT);
        Executor::execute($schema, Parser::parse("{ root { {$opening} {$innermostSelection} {$closing} } } {$fragments}"));
        self::assertInstanceOf(ResolveInfo::class, $seen);

        return $seen;
    }

    /** @return iterable<array{string}> */
    public static function selectionsInsideManyEnclosingTypes(): iterable
    {
        yield 'many fields' => [self::numbered('x%1$d: id', 1, self::INNERMOST_SELECTION_COUNT)];
        yield 'many fragments' => [str_repeat('... on Node { __typename } ', self::INNERMOST_SELECTION_COUNT)];
    }

    private function expectLookAheadLimitError(): void
    {
        $this->expectException(Error::class);
        $maxFields = ResolveInfo::MAX_LOOK_AHEAD_FIELDS;
        $this->expectExceptionMessage("Look-ahead exceeded the maximum number of fields: {$maxFields}.");
    }

    /** Joins $format with %1$d replaced by each number from $first to $last. */
    private static function numbered(string $format, int $first, int $last): string
    {
        $numbers = range($first, $last);
        $selections = array_map(
            static fn (int $number): string => sprintf($format, $number),
            $numbers
        );

        return implode(' ', $selections);
    }

    private static function binaryTree(int $depth): string
    {
        if ($depth === 0) {
            return 'leaf';
        }

        $subtree = self::binaryTree($depth - 1);

        return "leaf a { {$subtree} } b { {$subtree} }";
    }

    private static function binaryFragmentChain(string $operation, string $fragmentF, string $fragmentG, int $levels): string
    {
        $topOperation = sprintf($operation, $levels);
        $document = "{$topOperation}\nfragment F0 on BinaryNode { leaf }\nfragment G0 on BinaryNode { leaf }\n";
        foreach (range(1, $levels) as $level) {
            $bodyF = sprintf($fragmentF, $level - 1);
            $bodyG = sprintf($fragmentG, $level - 1);
            $document .= "fragment F{$level} on BinaryNode { {$bodyF} }\n";
            $document .= "fragment G{$level} on BinaryNode { {$bodyG} }\n";
        }

        return $document;
    }

    public function testLookAheadAcceptsManyDisjointFragmentSpreads(): void
    {
        $wide = new ObjectType([
            'name' => 'Wide',
            'fields' => self::fieldsOfType(Type::string(), 1500),
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $wide,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse(self::disjointFragmentSpreads(150, 10)));

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertCount(1500, $seen->getFieldSelection());
        self::assertCount(1500, $seen->getFieldSelectionWithAliases());
        self::assertCount(1500, $seen->lookAhead()->getReferencedFields());
    }

    /** @return array<string, array{type: Type}> */
    private static function fieldsOfType(Type $type, int $count): array
    {
        $fields = [];
        foreach (range(0, $count - 1) as $index) {
            $fields["s{$index}"] = ['type' => $type];
        }

        return $fields;
    }

    private static function disjointFragmentSpreads(int $fragmentCount, int $fieldsPerFragment): string
    {
        $spreads = [];
        $fragments = [];
        foreach (range(0, $fragmentCount - 1) as $fragmentIndex) {
            $spreads[] = "...C{$fragmentIndex}";
            $fragmentFields = [];
            foreach (range(0, $fieldsPerFragment - 1) as $fieldOffset) {
                $fieldIndex = $fragmentIndex * $fieldsPerFragment + $fieldOffset;
                $fragmentFields[] = "s{$fieldIndex}";
            }
            $fragmentBody = implode(' ', $fragmentFields);
            $fragments[] = "fragment C{$fragmentIndex} on Wide { {$fragmentBody} }";
        }
        $operationBody = implode(' ', $spreads);
        $fragmentDefinitions = implode("\n", $fragments);

        return "{ root { {$operationBody} } }\n{$fragmentDefinitions}";
    }

    public function testLookAheadCountsAListArgumentOfRepeatedFragmentsOnce(): void
    {
        $node = new ObjectType([
            'name' => 'Node',
            'fields' => [
                'byIds' => [
                    'type' => Type::string(),
                    'args' => ['ids' => Type::listOf(Type::int())],
                ],
            ],
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $node,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        $ids = range(1, 50000);
        Executor::execute(
            $schema,
            Parser::parse('query ($ids: [Int]) { root { ...ById ...ById ...ById } } fragment ById on Node { byIds(ids: $ids) }'),
            null,
            null,
            ['ids' => $ids]
        );

        self::assertInstanceOf(ResolveInfo::class, $seen);
        self::assertSame($ids, $seen->lookAhead()->queryPlan()['byIds']['args']['ids']);
        self::assertSame($ids, $seen->getFieldSelectionWithAliases()['byIds']['byIds']['args']['ids']);
    }

    /**
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws SyntaxError
     */
    private static function resolveInfoForUnionWithSelfField(string $document): ResolveInfo
    {
        $foo = null;
        $foo = new ObjectType([
            'name' => 'Foo',
            'fields' => static function () use (&$foo): array {
                return [
                    'x' => ['type' => Type::string()],
                    'Foo' => ['type' => $foo],
                ];
            },
        ]);
        $bar = new ObjectType([
            'name' => 'Bar',
            'fields' => ['y' => ['type' => Type::string()]],
        ]);
        $holder = new ObjectType([
            'name' => 'Holder',
            'fields' => ['union' => ['type' => new UnionType(['name' => 'FooOrBar', 'types' => [$foo, $bar]])]],
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $holder,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse($document));
        self::assertInstanceOf(ResolveInfo::class, $seen);

        return $seen;
    }

    /**
     * @param array<string, int> $executionOptions
     *
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws SyntaxError
     */
    private static function resolveInfoForBinaryNode(string $document, array $executionOptions = []): ResolveInfo
    {
        $node = null;
        $node = new ObjectType([
            'name' => 'BinaryNode',
            'fields' => static function () use (&$node): array {
                return [
                    'leaf' => ['type' => Type::string()],
                    'a' => ['type' => $node],
                    'b' => ['type' => $node],
                ];
            },
        ]);

        $seen = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $node,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$seen) {
                            $seen = $info;

                            return null;
                        },
                    ],
                ],
            ]),
        ]);

        Executor::execute($schema, Parser::parse($document), null, null, null, null, null, $executionOptions);
        self::assertInstanceOf(ResolveInfo::class, $seen);

        return $seen;
    }
}
