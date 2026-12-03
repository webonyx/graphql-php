<?php declare(strict_types=1);

namespace GraphQL\Tests\Type;

use GraphQL\Error\InvariantViolation;
use GraphQL\GraphQL;
use GraphQL\Tests\Executor\TestClasses\Dog;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\QueryPlan;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\UnionType;
use GraphQL\Type\Schema;
use PHPUnit\Framework\TestCase;

final class QueryPlanTest extends TestCase
{
    public function testQueryPlan(): void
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
            __typename
            author {
                name
                pic(width: 100, height: 200) {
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
        $expectedQueryPlan = [
            'author' => [
                'type' => $author,
                'args' => [],
                'fields' => [
                    'name' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'pic' => [
                        'type' => $image,
                        'args' => [
                            'width' => 100,
                            'height' => 200,
                        ],
                        'fields' => [
                            'url' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'width' => [
                                'type' => Type::int(),
                                'args' => [],
                                'fields' => [],
                            ],
                        ],
                    ],
                ],
            ],
            'image' => [
                'type' => $image,
                'args' => [],
                'fields' => [
                    'url' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'width' => [
                        'type' => Type::int(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'height' => [
                        'type' => Type::int(),
                        'args' => [],
                        'fields' => [],
                    ],
                ],
            ],
            'replies' => [
                'type' => Type::listOf($reply),
                'args' => [],
                'fields' => [
                    'body' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'author' => [
                        'type' => $author,
                        'args' => [],
                        'fields' => [
                            'id' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'name' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'pic' => [
                                'type' => $image,
                                'args' => [],
                                'fields' => [
                                    'url' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'width' => [
                                        'type' => Type::int(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'height' => [
                                        'type' => Type::int(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                ],
                            ],
                            'recentArticle' => [
                                'type' => $article,
                                'args' => [],
                                'fields' => [
                                    'id' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'title' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'body' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $expectedReferencedTypes = [
            'Image',
            'Author',
            'Article',
            'Reply',
        ];

        $expectedReferencedFields = [
            'author',
            'name',
            'pic',
            'url',
            'width',
            'image',
            'height',
            'replies',
            'body',
            'id',
            'recentArticle',
            'title',
        ];

        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

        $blogQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'article' => [
                    'type' => $article,
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$queryPlan) {
                        $queryPlan = $info->lookAhead();

                        return null;
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $blogQuery,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertSame(['data' => ['article' => null]], $result);
        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertEquals($expectedQueryPlan, $queryPlan->queryPlan());
        self::assertSame($expectedReferencedTypes, $queryPlan->getReferencedTypes());
        self::assertSame($expectedReferencedFields, $queryPlan->getReferencedFields());
        self::assertSame(['url', 'width', 'height'], $queryPlan->subFields('Image'));

        self::assertTrue($queryPlan->hasField('url'));
        self::assertFalse($queryPlan->hasField('test'));

        self::assertTrue($queryPlan->hasType('Image'));
        self::assertFalse($queryPlan->hasType('Test'));
    }

    public function testQueryPlanForWrappedTypes(): void
    {
        $article = new ObjectType([
            'name' => 'Article',
            'fields' => [
                'id' => ['type' => Type::string()],
            ],
        ]);

        $doc = '
      query Test {
        articles {
            id
        }
      }
';
        $expectedQueryPlan = [
            'id' => [
                'type' => Type::string(),
                'fields' => [],
                'args' => [],
            ],
        ];

        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

        $blogQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'articles' => [
                    'type' => Type::nonNull(Type::listOf($article)),
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$queryPlan): array {
                        $queryPlan = $info->lookAhead();

                        return [];
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $blogQuery,
        ]);
        GraphQL::executeQuery($schema, $doc);

        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame($expectedQueryPlan, $queryPlan->queryPlan());
    }

    public function testQueryPlanOnInterface(): void
    {
        $petType = new InterfaceType([
            'name' => 'Pet',
            'fields' => static fn (): array => [
                'name' => [
                    'type' => Type::string(),
                ],
            ],
        ]);

        $dogType = new ObjectType([
            'name' => 'Dog',
            'interfaces' => [$petType],
            'isTypeOf' => static fn ($obj): bool => $obj instanceof Dog,
            'fields' => static fn (): array => [
                'name' => ['type' => Type::string()],
                'woofs' => ['type' => Type::boolean()],
            ],
        ]);

        $query = 'query Test {
          pets {
            name
            ... on Dog {
              woofs
            }
          }
        }';

        $expectedQueryPlan = [
            'woofs' => [
                'type' => Type::boolean(),
                'fields' => [],
                'args' => [],
            ],
            'name' => [
                'type' => Type::string(),
                'args' => [],
                'fields' => [],
            ],
        ];

        $expectedReferencedTypes = [
            'Dog',
            'Pet',
        ];

        $expectedReferencedFields = [
            'name',
            'woofs',
        ];

        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

        $petsQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'pets' => [
                    'type' => Type::listOf($petType),
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$queryPlan): array {
                        $queryPlan = $info->lookAhead();

                        return [];
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $petsQuery,
            'types' => [$dogType],
            'typeLoader' => static function (string $name) use ($dogType, $petType) {
                switch ($name) {
                    case 'Dog': return $dogType;
                    case 'Pet': return $petType;
                    default: throw new \Exception("Unexpected {$name}");
                }
            },
        ]);
        GraphQL::executeQuery($schema, $query)->toArray();

        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertEquals($expectedQueryPlan, $queryPlan->queryPlan());
        self::assertSame($expectedReferencedTypes, $queryPlan->getReferencedTypes());
        self::assertSame($expectedReferencedFields, $queryPlan->getReferencedFields());
        self::assertSame(['woofs'], $queryPlan->subFields('Dog'));

        self::assertTrue($queryPlan->hasField('name'));
        self::assertFalse($queryPlan->hasField('test'));

        self::assertTrue($queryPlan->hasType('Dog'));
        self::assertFalse($queryPlan->hasType('Test'));
    }

    public function testQueryPlanTypenameOnUnion(): void
    {
        $dogType = new ObjectType([
            'name' => 'Dog',
            'isTypeOf' => static fn ($obj): bool => $obj instanceof Dog,
            'fields' => static fn (): array => [
                'name' => ['type' => Type::string()],
            ],
        ]);

        $petType = new UnionType([
            'name' => 'Pet',
            'types' => [$dogType],
        ]);

        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;
        $petsQuery = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'pets' => [
                    'type' => Type::listOf($petType),
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$queryPlan): array {
                        $queryPlan = $info->lookAhead();

                        return [];
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $petsQuery,
        ]);
        GraphQL::executeQuery($schema, /** @lang GraphQL */ '
        {
          pets {
            __typename
          }
        }
        ');

        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame([], $queryPlan->queryPlan());
        self::assertSame(['Pet'], $queryPlan->getReferencedTypes());
        self::assertSame([], $queryPlan->getReferencedFields());
        self::assertSame([], $queryPlan->subFields('Dog'));

        // TODO really? maybe change in next major version
        self::assertFalse($queryPlan->hasField('__typename'));
        self::assertFalse($queryPlan->hasField('non-existent'));

        self::assertTrue($queryPlan->hasType('Pet'));
        self::assertFalse($queryPlan->hasType('Dog'));
        self::assertFalse($queryPlan->hasType('Non-Existent'));
    }

    public function testMergedFragmentsQueryPlan(): void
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
                pic(width: 100, height: 200) {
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

        $expectedQueryPlan = [
            'author' => [
                'type' => $author,
                'args' => [],
                'fields' => [
                    'name' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'pic' => [
                        'type' => $image,
                        'args' => [
                            'width' => 100,
                            'height' => 200,
                        ],
                        'fields' => [
                            'url' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'width' => [
                                'type' => Type::int(),
                                'args' => [],
                                'fields' => [],
                            ],
                        ],
                    ],
                ],
            ],
            'image' => [
                'type' => $image,
                'args' => [],
                'fields' => [
                    'url' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'width' => [
                        'type' => Type::int(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'height' => [
                        'type' => Type::int(),
                        'args' => [],
                        'fields' => [],
                    ],
                ],
            ],
            'replies' => [
                'type' => Type::listOf($reply),
                'args' => [],
                'fields' => [
                    'body' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                    'author' => [
                        'type' => $author,
                        'args' => [],
                        'fields' => [
                            'id' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'name' => [
                                'type' => Type::string(),
                                'args' => [],
                                'fields' => [],
                            ],
                            'pic' => [
                                'type' => $image,
                                'args' => [],
                                'fields' => [
                                    'url' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'width' => [
                                        'type' => Type::int(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'height' => [
                                        'type' => Type::int(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                ],
                            ],
                            'recentArticle' => [
                                'type' => $article,
                                'args' => [],
                                'fields' => [
                                    'id' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'title' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                    'body' => [
                                        'type' => Type::string(),
                                        'args' => [],
                                        'fields' => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $expectedReferencedTypes = [
            'Image',
            'Author',
            'Reply',
            'Article',
        ];

        $expectedReferencedFields = [
            'author',
            'name',
            'pic',
            'url',
            'width',
            'image',
            'height',
            'replies',
            'body',
            'id',
            'recentArticle',
            'title',
        ];

        $hasCalled = false;
        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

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
                        &$queryPlan
                    ) {
                        $hasCalled = true;
                        $queryPlan = $info->lookAhead();

                        return null;
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $blogQuery,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertNotNull($queryPlan);

        self::assertTrue($hasCalled);
        self::assertSame(['data' => ['article' => null]], $result);
        self::assertEquals($expectedQueryPlan, $queryPlan->queryPlan());
        self::assertSame($expectedReferencedTypes, $queryPlan->getReferencedTypes());
        self::assertSame($expectedReferencedFields, $queryPlan->getReferencedFields());
        self::assertSame(['url', 'width', 'height'], $queryPlan->subFields('Image'));

        self::assertTrue($queryPlan->hasField('url'));
        self::assertFalse($queryPlan->hasField('test'));

        self::assertTrue($queryPlan->hasType('Image'));
        self::assertFalse($queryPlan->hasType('Test'));
    }

    public function testQueryPlanGroupingImplementorFieldsForAbstractTypes(): void
    {
        $car = null;

        $item = new InterfaceType([
            'name' => 'Item',
            'fields' => [
                'id' => Type::int(),
                'owner' => Type::string(),
            ],
            'resolveType' => static function () use (&$car) {
                return $car;
            },
        ]);

        $manualTransmission = new ObjectType([
            'name' => 'ManualTransmission',
            'fields' => [
                'speed' => Type::int(),
                'overdrive' => Type::boolean(),
            ],
        ]);

        $automaticTransmission = new ObjectType([
            'name' => 'AutomaticTransmission',
            'fields' => [
                'speed' => Type::int(),
                'sportMode' => Type::boolean(),
            ],
        ]);

        $transmission = new UnionType([
            'name' => 'Transmission',
            'types' => [$manualTransmission, $automaticTransmission],
            'resolveType' => static fn (): ObjectType => $manualTransmission,
        ]);

        $car = new ObjectType([
            'name' => 'Car',
            'fields' => [
                'id' => Type::int(),
                'owner' => Type::string(),
                'mark' => Type::string(),
                'model' => Type::string(),
                'transmission' => $transmission,
            ],
            'interfaces' => [$item],
        ]);

        $building = new ObjectType([
            'name' => 'Building',
            'fields' => [
                'id' => Type::int(),
                'owner' => Type::string(),
                'city' => Type::string(),
                'address' => Type::string(),
            ],
            'interfaces' => [$item],
        ]);

        $query = '{
            item {
                id
                owner
                ... on Car {
                    mark
                    model
                    transmission {
                        ... on ManualTransmission {
                            speed
                            overdrive
                        }
                        ... on AutomaticTransmission {
                            speed
                            sportMode
                        }
                    }
                }
                ... on Building {
                    city
                }
                ...BuildingFragment
            }
        }
        fragment BuildingFragment on Building {
            address
        }';

        $expectedResult = [
            'data' => ['item' => null],
        ];

        $expectedQueryPlan = [
            'fields' => [
                'id' => [
                    'type' => Type::int(),
                    'fields' => [],
                    'args' => [],
                ],
                'owner' => [
                    'type' => Type::string(),
                    'fields' => [],
                    'args' => [],
                ],
            ],
            'implementors' => [
                'Car' => [
                    'type' => $car,
                    'fields' => [
                        'mark' => [
                            'type' => Type::string(),
                            'fields' => [],
                            'args' => [],
                        ],
                        'model' => [
                            'type' => Type::string(),
                            'fields' => [],
                            'args' => [],
                        ],
                        'transmission' => [
                            'type' => $transmission,
                            'fields' => [],
                            'args' => [],
                            'implementors' => [
                                'ManualTransmission' => [
                                    'type' => $manualTransmission,
                                    'fields' => [
                                        'speed' => [
                                            'type' => Type::int(),
                                            'fields' => [],
                                            'args' => [],
                                        ],
                                        'overdrive' => [
                                            'type' => Type::boolean(),
                                            'fields' => [],
                                            'args' => [],
                                        ],
                                    ],
                                ],
                                'AutomaticTransmission' => [
                                    'type' => $automaticTransmission,
                                    'fields' => [
                                        'speed' => [
                                            'type' => Type::int(),
                                            'fields' => [],
                                            'args' => [],
                                        ],
                                        'sportMode' => [
                                            'type' => Type::boolean(),
                                            'fields' => [],
                                            'args' => [],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'Building' => [
                    'type' => $building,
                    'fields' => [
                        'city' => [
                            'type' => Type::string(),
                            'fields' => [],
                            'args' => [],
                        ],
                        'address' => [
                            'type' => Type::string(),
                            'fields' => [],
                            'args' => [],
                        ],
                    ],
                ],
            ],
        ];

        $expectedReferencedTypes = ['ManualTransmission', 'AutomaticTransmission', 'Transmission', 'Car', 'Building', 'Item'];

        $expectedReferencedFields = ['id', 'owner', 'mark', 'model', 'transmission', 'speed', 'overdrive', 'sportMode', 'city', 'address'];

        $expectedItemSubFields = ['id', 'owner'];
        $expectedBuildingSubFields = ['city', 'address'];

        $hasCalled = false;
        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

        $root = new ObjectType([
            'name' => 'Query',
            'fields' => [
                'item' => [
                    'type' => $item,
                    'resolve' => static function ($value, array $args, $context, ResolveInfo $info) use (&$hasCalled, &$queryPlan) {
                        $hasCalled = true;
                        $queryPlan = $info->lookAhead([
                            'groupImplementorFields' => true,
                        ]);

                        return null;
                    },
                ],
            ],
        ]);

        $schema = new Schema([
            'query' => $root,
            'types' => [$car, $building],
        ]);
        $result = GraphQL::executeQuery($schema, $query)->toArray();

        self::assertNotNull($queryPlan);

        self::assertTrue($hasCalled);
        self::assertSame($expectedResult, $result);
        self::assertSame($expectedQueryPlan, $queryPlan->queryPlan());
        self::assertSame($expectedReferencedTypes, $queryPlan->getReferencedTypes());
        self::assertSame($expectedReferencedFields, $queryPlan->getReferencedFields());
        self::assertSame($expectedItemSubFields, $queryPlan->subFields('Item'));
        self::assertSame($expectedBuildingSubFields, $queryPlan->subFields('Building'));
    }

    /**
     * Every field resolves to a Car, so the executed result cross-checks the plan for that runtime type.
     *
     * @see https://github.com/webonyx/graphql-php/issues/1949
     *
     * @param array<string, mixed> $expectedResult
     * @param array<string, mixed> $expectedQueryPlan
     *
     * @dataProvider nestedFragmentsWithImplementors
     */
    public function testQueryPlanGroupsImplementorsOfNestedFragments(Schema $schema, string $query, array $expectedResult, array $expectedQueryPlan): void
    {
        /** @var \ArrayObject<string, QueryPlan|null> $context */
        $context = new \ArrayObject();

        $result = GraphQL::executeQuery($schema, $query, null, $context)->toArray();

        self::assertSame(['data' => $expectedResult], $result);
        $queryPlan = $context['queryPlan'];
        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame($expectedQueryPlan, $queryPlan->queryPlan());
    }

    /**
     * @throws InvariantViolation
     *
     * @return iterable<string, array{
     *     schema: Schema,
     *     query: string,
     *     expectedResult: array<string, mixed>,
     *     expectedQueryPlan: array<string, mixed>,
     * }>
     */
    public static function nestedFragmentsWithImplementors(): iterable
    {
        $resolveCar = static fn (): string => 'Car';

        $vehicle = new InterfaceType([
            'name' => 'Vehicle',
            'fields' => [
                'wheels' => ['type' => Type::int()],
            ],
            'resolveType' => $resolveCar,
        ]);

        $asset = new InterfaceType([
            'name' => 'Asset',
            'fields' => [
                'value' => ['type' => Type::int()],
            ],
            'resolveType' => $resolveCar,
        ]);

        $car = new ObjectType([
            'name' => 'Car',
            'interfaces' => [$vehicle, $asset],
            'fields' => [
                'wheels' => ['type' => Type::int()],
                'value' => ['type' => Type::int()],
                'mark' => ['type' => Type::string()],
            ],
        ]);

        $building = new ObjectType([
            'name' => 'Building',
            'interfaces' => [$asset],
            'fields' => [
                'value' => ['type' => Type::int()],
                'city' => ['type' => Type::string()],
            ],
        ]);

        $item = new UnionType([
            'name' => 'Item',
            'types' => [$car, $building],
            'resolveType' => $resolveCar,
        ]);

        /** @param \ArrayObject<string, QueryPlan|null> $context */
        $resolveWithQueryPlan = static function ($rootValue, array $args, \ArrayObject $context, ResolveInfo $info): array {
            $context['queryPlan'] = $info->lookAhead(['groupImplementorFields' => true]);

            return [
                'wheels' => 4,
                'value' => 10000,
                'mark' => 'Tesla',
            ];
        };

        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'car' => [
                        'type' => $car,
                        'resolve' => $resolveWithQueryPlan,
                    ],
                    'item' => [
                        'type' => $item,
                        'resolve' => $resolveWithQueryPlan,
                    ],
                    'vehicle' => [
                        'type' => $vehicle,
                        'resolve' => $resolveWithQueryPlan,
                    ],
                ],
            ]),
            'types' => [$building],
        ]);

        $mark = [
            'mark' => [
                'type' => Type::string(),
                'fields' => [],
                'args' => [],
            ],
        ];
        $city = [
            'city' => [
                'type' => Type::string(),
                'fields' => [],
                'args' => [],
            ],
        ];
        $carAndBuildingImplementors = [
            'fields' => [],
            'implementors' => [
                'Car' => [
                    'type' => $car,
                    'fields' => $mark,
                ],
                'Building' => [
                    'type' => $building,
                    'fields' => $city,
                ],
            ],
        ];

        yield 'named fragment on abstract type' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              item {
                ...ItemFields
              }
            }

            fragment ItemFields on Item {
              ... on Car {
                mark
              }
              ... on Building {
                city
              }
            }
            GRAPHQL,
            'expectedResult' => ['item' => ['mark' => 'Tesla']],
            'expectedQueryPlan' => $carAndBuildingImplementors,
        ];

        yield 'inline fragment on abstract type' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              item {
                ... on Item {
                  ... on Car {
                    mark
                  }
                  ... on Building {
                    city
                  }
                }
              }
            }
            GRAPHQL,
            'expectedResult' => ['item' => ['mark' => 'Tesla']],
            'expectedQueryPlan' => $carAndBuildingImplementors,
        ];

        yield 'inline fragment without type condition' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              item {
                ... {
                  ... on Car {
                    mark
                  }
                  ... on Building {
                    city
                  }
                }
              }
            }
            GRAPHQL,
            'expectedResult' => ['item' => ['mark' => 'Tesla']],
            'expectedQueryPlan' => $carAndBuildingImplementors,
        ];

        yield 'concrete parent takes the fields of its own implementor' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              car {
                ...ItemFields
              }
            }

            fragment ItemFields on Item {
              ... on Car {
                mark
              }
              ... on Building {
                city
              }
            }
            GRAPHQL,
            'expectedResult' => ['car' => ['mark' => 'Tesla']],
            'expectedQueryPlan' => ['fields' => $mark],
        ];

        yield 'concrete parent ignores the fields of other implementors' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              car {
                __typename
                ... on Item {
                  ... on Building {
                    city
                  }
                }
              }
            }
            GRAPHQL,
            'expectedResult' => ['car' => ['__typename' => 'Car']],
            'expectedQueryPlan' => ['fields' => []],
        ];

        yield 'abstract parent omits implementors it cannot resolve to' => [
            'schema' => $schema,
            'query' => <<<'GRAPHQL'
            {
              vehicle {
                ... on Asset {
                  ... on Car {
                    mark
                  }
                  ... on Building {
                    city
                  }
                }
              }
            }
            GRAPHQL,
            'expectedResult' => ['vehicle' => ['mark' => 'Tesla']],
            'expectedQueryPlan' => [
                'fields' => [],
                'implementors' => [
                    'Car' => [
                        'type' => $car,
                        'fields' => $mark,
                    ],
                ],
            ],
        ];
    }

    public function testQueryPlanForMultipleFieldNodes(): void
    {
        /** @var ObjectType|null $entity */
        $entity = null;

        $subEntity = new ObjectType([
            'name' => 'SubEntity',
            'fields' => static function () use (&$entity): array {
                return [
                    'id' => ['type' => Type::string()],
                    'entity' => ['type' => $entity],
                ];
            },
        ]);

        $entity = new ObjectType([
            'name' => 'Entity',
            'fields' => [
                'subEntity' => ['type' => $subEntity],
            ],
        ]);

        $doc = /** @lang GraphQL */ <<<GRAPHQL
query Test {
    entity {
        subEntity {
            id
        }
    }
    entity {
        subEntity {
            id
        }
    }
}
GRAPHQL;

        $expectedQueryPlan = [
            'subEntity' => [
                'type' => $subEntity,
                'args' => [],
                'fields' => [
                    'id' => [
                        'type' => Type::string(),
                        'args' => [],
                        'fields' => [],
                    ],
                ],
            ],
        ];

        $hasCalled = false;
        /** @var QueryPlan|null $queryPlan */
        $queryPlan = null;

        $query = new ObjectType(
            [
                'name' => 'Query',
                'fields' => [
                    'entity' => [
                        'type' => $entity,
                        'resolve' => static function (
                            $value,
                            array $args,
                            $context,
                            ResolveInfo $info
                        ) use (
                            &$hasCalled,
                            &$queryPlan
                        ) {
                            $hasCalled = true;
                            $queryPlan = $info->lookAhead();

                            return null;
                        },
                    ],
                ],
            ]
        );

        $schema = new Schema([
            'query' => $query,
        ]);
        $result = GraphQL::executeQuery($schema, $doc)->toArray();

        self::assertTrue($hasCalled);
        self::assertSame(['data' => ['entity' => null]], $result);
        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertEquals($expectedQueryPlan, $queryPlan->queryPlan());
    }

    public function testQueryPlanKeepsArgumentsOfTheFirstExclusiveType(): void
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

        $queryPlan = null;
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'root' => [
                        'type' => $withDummy,
                        'resolve' => static function ($_, array $__, $___, ResolveInfo $info) use (&$queryPlan) {
                            $queryPlan = $info->lookAhead();

                            return null;
                        },
                    ],
                ],
            ]),
            'types' => [$withBoolean, $withList],
        ]);

        $result = GraphQL::executeQuery($schema, '{ root { ... on WithBoolean { x(a: true) } ... on WithList { x(a: [1]) } } }');

        self::assertSame(['data' => ['root' => null]], $result->toArray());
        self::assertInstanceOf(QueryPlan::class, $queryPlan);
        self::assertSame(['a' => true], $queryPlan->queryPlan()['x']['args']);
    }
}
