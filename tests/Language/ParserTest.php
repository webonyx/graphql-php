<?php declare(strict_types=1);

namespace GraphQL\Tests\Language;

use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\ArgumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\Location;
use GraphQL\Language\AST\NameNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Language\AST\VariableDefinitionNode;
use GraphQL\Language\AST\VariableNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Language\SourceLocation;
use GraphQL\Language\Token;
use GraphQL\Tests\TestCaseBase;
use GraphQL\Utils\Utils;

use function Safe\file_get_contents;

/**
 * @phpstan-import-type ParserOptions from Parser
 */
final class ParserTest extends TestCaseBase
{
    /** @return iterable<array{0: string, 1: string, 2: string, 3?: list<int>, 4?: list<SourceLocation>}> */
    public static function parseProvidesUsefulErrors(): iterable
    {
        yield [
            '{',
            'Syntax Error: Expected Name, found <EOF>',
            "Syntax Error: Expected Name, found <EOF>\n\nGraphQL request (1:2)\n1: {\n    ^\n",
            [1],
            [
                new SourceLocation(
                    1,
                    2
                ),
            ],
        ];
        yield [
            '{ ...MissingOn }
fragment MissingOn Type
',
            'Syntax Error: Expected "on", found Name "Type"',
            "Syntax Error: Expected \"on\", found Name \"Type\"\n\nGraphQL request (2:20)\n1: { ...MissingOn }\n2: fragment MissingOn Type\n                      ^\n3: \n",
        ];
        yield [
            '{ field: {} }',
            'Syntax Error: Expected Name, found {',
            "Syntax Error: Expected Name, found {\n\nGraphQL request (1:10)\n1: { field: {} }\n            ^\n",
        ];
        yield [
            'notanoperation Foo { field }',
            'Syntax Error: Unexpected Name "notanoperation"',
            "Syntax Error: Unexpected Name \"notanoperation\"\n\nGraphQL request (1:1)\n1: notanoperation Foo { field }\n   ^\n",
        ];
        yield [
            '...',
            'Syntax Error: Unexpected ...',
            "Syntax Error: Unexpected ...\n\nGraphQL request (1:1)\n1: ...\n   ^\n",
        ];
    }

    /**
     * @see it('parse provides useful errors')
     *
     * @param list<int> $expectedPositions
     * @param list<SourceLocation> $expectedLocations
     *
     * @dataProvider parseProvidesUsefulErrors
     */
    public function testParseProvidesUsefulErrors(
        string $str,
        string $expectedMessage,
        string $stringRepresentation,
        ?array $expectedPositions = null,
        ?array $expectedLocations = null
    ): void {
        try {
            Parser::parse($str);
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $e) {
            self::assertSame($expectedMessage, $e->getMessage());
            self::assertSame($stringRepresentation, (string) $e);

            if (is_array($expectedPositions)) {
                self::assertEquals($expectedPositions, $e->getPositions());
            }

            if (is_array($expectedLocations)) {
                self::assertEquals($expectedLocations, $e->getLocations());
            }
        }
    }

    /** @see it('parse provides useful error when using source') */
    public function testParseProvidesUsefulErrorWhenUsingSource(): void
    {
        try {
            Parser::parse(new Source('query', 'MyQuery.graphql'));
            self::fail('Expected exception not thrown');
        } catch (SyntaxError $error) {
            self::assertSame(
                "Syntax Error: Expected {, found <EOF>\n\nMyQuery.graphql (1:6)\n1: query\n        ^\n",
                (string) $error
            );
        }
    }

    /** @see it('parses variable inline values') */
    public function testParsesVariableInlineValues(): void
    {
        Parser::parse('{ field(complex: { a: { b: [ $var ] } }) }');
        $this->assertDidNotCrash();
    }

    /** @see it('parses constant default values') */
    public function testParsesConstantDefaultValues(): void
    {
        $this->expectSyntaxError(
            'query Foo($x: Complex = { a: { b: [ $var ] } }) { field }',
            'Unexpected $',
            $this->loc(1, 37)
        );
    }

    /** @see it('parses variable definition directives') */
    public function testParsesVariableDefinitionDirectives(): void
    {
        Parser::parse('query Foo($x: Boolean = false @bar) { field }');
        $this->assertDidNotCrash();
    }

    /**
     * @throws \JsonException
     * @throws SyntaxError
     */
    /**
     * @param ParserOptions $options
     *
     * @throws \JsonException
     */
    private function expectSyntaxError(string $text, string $message, SourceLocation $location, array $options = []): void
    {
        try {
            Parser::parse($text, $options);
            self::fail('Expected a SyntaxError.');
        } catch (SyntaxError $error) {
            self::assertStringContainsString($message, $error->getMessage());
            self::assertEquals([$location], $error->getLocations());
        }
    }

    private function loc(int $line, int $column): SourceLocation
    {
        return new SourceLocation($line, $column);
    }

    /** @see it('does not accept fragments spread of "on"') */
    public function testDoesNotAcceptFragmentsNamedOn(): void
    {
        $this->expectSyntaxError(
            'fragment on on on { on }',
            'Unexpected Name "on"',
            $this->loc(1, 10)
        );
    }

    /** @see it('does not accept fragments spread of "on"') */
    public function testDoesNotAcceptFragmentSpreadOfOn(): void
    {
        $this->expectSyntaxError(
            '{ ...on }',
            'Expected Name, found }',
            $this->loc(1, 9)
        );
    }

    /** @see it('parses multi-byte characters') */
    public function testParsesMultiByteCharacters(): void
    {
        // Note: \u0A0A could be naively interpreted as two line-feed chars.

        $char = Utils::chr(0x0A0A);
        $query = <<<HEREDOC
        # This comment has a {$char} multi-byte character.
        { field(arg: "Has a {$char} multi-byte character.") }
HEREDOC;

        $result = Parser::parse($query, ['noLocation' => true]);

        $expected = new SelectionSetNode([
            'selections' => new NodeList([
                new FieldNode([
                    'name' => new NameNode(['value' => 'field']),
                    'arguments' => new NodeList([
                        new ArgumentNode([
                            'name' => new NameNode(['value' => 'arg']),
                            'value' => new StringValueNode([
                                'value' => "Has a {$char} multi-byte character.",
                            ]),
                        ]),
                    ]),
                    'directives' => new NodeList([]),
                ]),
            ]),
        ]);

        /** @var OperationDefinitionNode $operationDefinition */
        $operationDefinition = $result->definitions[0];
        self::assertEquals($expected, $operationDefinition->selectionSet);
    }

    /** @see it('parses kitchen sink') */
    public function testParsesKitchenSink(): void
    {
        // Following should not throw:
        $kitchenSink = file_get_contents(__DIR__ . '/kitchen-sink.graphql');
        $result = Parser::parse($kitchenSink);
        self::assertNotEmpty($result);
    }

    /** allows non-keywords anywhere a Name is allowed. */
    public function testAllowsNonKeywordsAnywhereANameIsAllowed(): void
    {
        $nonKeywords = [
            'on',
            'fragment',
            'query',
            'mutation',
            'subscription',
            'true',
            'false',
        ];
        foreach ($nonKeywords as $keyword) {
            $fragmentName = $keyword;
            if ($keyword === 'on') {
                $fragmentName = 'a';
            }

            // Expected not to throw:
            $result = Parser::parse(
                <<<GRAPHQL
query {$keyword} {
... {$fragmentName}
... on {$keyword} { field }
}
fragment {$fragmentName} on Type {
{$keyword}({$keyword}: \${$keyword}) @{$keyword}({$keyword}: {$keyword})
}
fragment {$fragmentName} on Type {
  {$keyword}({$keyword}: \${$keyword}) @{$keyword}({$keyword}: {$keyword})	
}
GRAPHQL
            );
            self::assertNotEmpty($result);
        }
    }

    /** @see it('parses anonymous mutation operations') */
    public function testParsessAnonymousMutationOperations(): void
    {
        Parser::parse('
          mutation {
            mutationField
          }
        ');
        $this->assertDidNotCrash();
    }

    /** @see it('parses anonymous subscription operations') */
    public function testParsesAnonymousSubscriptionOperations(): void
    {
        Parser::parse('
          subscription {
            subscriptionField
          }
        ');
        $this->assertDidNotCrash();
    }

    /** @see it('parses named mutation operations') */
    public function testParsesNamedMutationOperations(): void
    {
        Parser::parse('
          mutation Foo {
            mutationField
          }
        ');
        $this->assertDidNotCrash();
    }

    /** @see it('parses named subscription operations') */
    public function testParsesNamedSubscriptionOperations(): void
    {
        Parser::parse('
          subscription Foo {
            subscriptionField
          }
        ');
        $this->assertDidNotCrash();
    }

    /** @see it('creates ast') */
    public function testParseCreatesAst(): void
    {
        $source = new Source('{
  node(id: 4) {
    id,
    name
  }
}
');
        $result = Parser::parse($source);

        $loc = static fn (int $start, int $end): array => [
            'start' => $start,
            'end' => $end,
        ];

        $expected = [
            'kind' => NodeKind::DOCUMENT,
            'loc' => $loc(0, 41),
            'definitions' => [
                [
                    'kind' => NodeKind::OPERATION_DEFINITION,
                    'loc' => $loc(0, 40),
                    'operation' => 'query',
                    // 'name'                => undefined,
                    'variableDefinitions' => [],
                    'directives' => [],
                    'selectionSet' => [
                        'kind' => NodeKind::SELECTION_SET,
                        'loc' => $loc(0, 40),
                        'selections' => [
                            [
                                'kind' => NodeKind::FIELD,
                                'loc' => $loc(4, 38),
                                // 'alias'        => undefined,
                                'name' => [
                                    'kind' => NodeKind::NAME,
                                    'loc' => $loc(4, 8),
                                    'value' => 'node',
                                ],
                                'arguments' => [
                                    [
                                        'kind' => NodeKind::ARGUMENT,
                                        'loc' => $loc(9, 14),
                                        'value' => [
                                            'kind' => NodeKind::INT,
                                            'loc' => $loc(13, 14),
                                            'value' => '4',
                                        ],
                                        'name' => [
                                            'kind' => NodeKind::NAME,
                                            'loc' => $loc(9, 11),
                                            'value' => 'id',
                                        ],
                                    ],
                                ],
                                'directives' => [],
                                'selectionSet' => [
                                    'kind' => NodeKind::SELECTION_SET,
                                    'loc' => $loc(16, 38),
                                    'selections' => [
                                        [
                                            'kind' => NodeKind::FIELD,
                                            'loc' => $loc(22, 24),
                                            // 'alias' => undefined,
                                            'name' => [
                                                'kind' => NodeKind::NAME,
                                                'loc' => $loc(22, 24),
                                                'value' => 'id',
                                            ],
                                            'arguments' => [],
                                            'directives' => [],
                                            // 'selectionSet' => undefined,
                                        ],
                                        [
                                            'kind' => NodeKind::FIELD,
                                            'loc' => $loc(30, 34),
                                            // 'alias' => undefined,
                                            'name' => [
                                                'kind' => NodeKind::NAME,
                                                'loc' => $loc(30, 34),
                                                'value' => 'name',
                                            ],
                                            'arguments' => [],
                                            'directives' => [],
                                            // 'selectionSet' => undefined,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        self::assertArrayEquals($expected, $result->toArray());
    }

    /** @see it('creates ast from nameless query without variables') */
    public function testParseCreatesAstFromNamelessQueryWithoutVariables(): void
    {
        $source = new Source('query {
  node {
    id
  }
}
');
        $result = Parser::parse($source);

        $loc = static fn (int $start, int $end): array => [
            'start' => $start,
            'end' => $end,
        ];

        $expected = [
            'kind' => NodeKind::DOCUMENT,
            'loc' => $loc(0, 30),
            'definitions' => [
                [
                    'kind' => NodeKind::OPERATION_DEFINITION,
                    'loc' => $loc(0, 29),
                    'operation' => 'query',
                    // 'name'                => undefined,
                    'variableDefinitions' => [],
                    'directives' => [],
                    'selectionSet' => [
                        'kind' => NodeKind::SELECTION_SET,
                        'loc' => $loc(6, 29),
                        'selections' => [
                            [
                                'kind' => NodeKind::FIELD,
                                'loc' => $loc(10, 27),
                                // 'alias'        => undefined,
                                'name' => [
                                    'kind' => NodeKind::NAME,
                                    'loc' => $loc(10, 14),
                                    'value' => 'node',
                                ],
                                'arguments' => [],
                                'directives' => [],
                                'selectionSet' => [
                                    'kind' => NodeKind::SELECTION_SET,
                                    'loc' => $loc(15, 27),
                                    'selections' => [
                                        [
                                            'kind' => NodeKind::FIELD,
                                            'loc' => $loc(21, 23),
                                            // 'alias'        => undefined,
                                            'name' => [
                                                'kind' => NodeKind::NAME,
                                                'loc' => $loc(21, 23),
                                                'value' => 'id',
                                            ],
                                            'arguments' => [],
                                            'directives' => [],
                                            // 'selectionSet' => undefined,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        self::assertArrayEquals($expected, $result->toArray());
    }

    private static function assertLocation(int $start, int $end, Node $node): void
    {
        self::assertInstanceOf(Location::class, $node->loc);
        self::assertSame(['start' => $start, 'end' => $end], $node->loc->toArray());
    }

    /** @see it('creates ast from nameless query with description') */
    public function testCreatesAstFromNamelessQueryWithDescription(): void
    {
        $operation = Parser::parse(<<<'GRAPHQL'
            "Description"
            query {
              node {
                id
              }
            }
            GRAPHQL)->definitions[0];

        self::assertInstanceOf(OperationDefinitionNode::class, $operation);
        self::assertNull($operation->name);
        self::assertLocation(0, 43, $operation);

        self::assertInstanceOf(StringValueNode::class, $operation->description);
        self::assertSame('Description', $operation->description->value);
        self::assertFalse($operation->description->block);
        self::assertLocation(0, 13, $operation->description);
    }

    /** @see it('parses operation with description and variable descriptions') */
    public function testParsesOperationWithDescriptionAndVariableDescriptions(): void
    {
        $operation = Parser::operationDefinition(<<<'GRAPHQL'
            "Operation description"
            query myQuery(
              "Variable a description"
              $a: Int,
              """Variable b
            multiline description"""
              $b: String
              $c: Boolean
            ) {
              field(a: $a, b: $b, c: $c)
            }
            GRAPHQL);

        self::assertInstanceOf(StringValueNode::class, $operation->description);
        self::assertSame('Operation description', $operation->description->value);

        [$a, $b, $c] = iterator_to_array($operation->variableDefinitions);

        self::assertInstanceOf(StringValueNode::class, $a->description);
        self::assertSame('Variable a description', $a->description->value);
        self::assertLocation(41, 75, $a);
        self::assertSame('a', $a->variable->name->value);

        self::assertInstanceOf(StringValueNode::class, $b->description);
        self::assertSame("Variable b\nmultiline description", $b->description->value);
        self::assertTrue($b->description->block);

        self::assertNull($c->description);
    }

    /** @see it('descriptions on a short-hand query produce a sensible error') */
    public function testDescriptionsOnAShortHandQueryProduceASensibleError(): void
    {
        try {
            Parser::parse('{ a } """Invalid""" { __typename }');
            self::fail('Expected a syntax error.');
        } catch (SyntaxError $error) {
            self::assertSame('Syntax Error: Unexpected description, descriptions are not supported on shorthand queries.', $error->getMessage());
            self::assertEquals([new SourceLocation(1, 7)], $error->getLocations());
        }
    }

    public function testDescriptionOnAShortHandQueryInPartialParsing(): void
    {
        try {
            Parser::operationDefinition('"desc" { a }');
            self::fail('Expected a syntax error.');
        } catch (SyntaxError $error) {
            self::assertSame('Syntax Error: Unexpected description, descriptions are not supported on shorthand queries.', $error->getMessage());
            self::assertEquals([new SourceLocation(1, 1)], $error->getLocations());
        }
    }

    /** @see it('parses variable definition with description, default value, and directives') */
    public function testParsesVariableDefinitionWithDescriptionDefaultValueAndDirectives(): void
    {
        $variable = Parser::variableDefinition('"desc" $foo: Int = 42 @dir');

        self::assertInstanceOf(StringValueNode::class, $variable->description);
        self::assertSame('desc', $variable->description->value);
        self::assertSame('foo', $variable->variable->name->value);
        self::assertInstanceOf(IntValueNode::class, $variable->defaultValue);
        self::assertCount(1, $variable->directives);
    }

    public function testParsesFragmentWithDescription(): void
    {
        $fragment = Parser::parse('"Fragment description" fragment Foo on Bar { baz }')->definitions[0];

        self::assertInstanceOf(FragmentDefinitionNode::class, $fragment);
        self::assertInstanceOf(StringValueNode::class, $fragment->description);
        self::assertSame('Fragment description', $fragment->description->value);
        self::assertLocation(0, 50, $fragment);
    }

    /** @see it('parses fragment with variable description (legacy)') */
    public function testParsesFragmentWithVariableDescription(): void
    {
        $fragment = Parser::fragmentDefinition('fragment Foo("desc" $foo: Int) on Bar { baz }', ['experimentalFragmentVariables' => true]);

        $variable = $fragment->variableDefinitions[0] ?? null;
        self::assertInstanceOf(VariableDefinitionNode::class, $variable);
        self::assertInstanceOf(StringValueNode::class, $variable->description);
        self::assertSame('desc', $variable->description->value);
    }

    /** @see it('allows parsing without source location information') */
    public function testAllowsParsingWithoutSourceLocationInformation(): void
    {
        $source = new Source('{ id }');
        $result = Parser::parse($source, ['noLocation' => true]);

        self::assertEquals(null, $result->loc);
    }

    /** @see it('Experimental: allows parsing fragment defined variables') */
    public function testExperimentalAllowsParsingFragmentDefinedVariables(): void
    {
        $source = new Source('fragment a($v: Boolean = false) on t { f(v: $v) }');
        // not throw
        Parser::parse($source, ['experimentalFragmentVariables' => true]);

        $this->expectException(SyntaxError::class);
        Parser::parse($source);
    }

    public function testRejectsFragmentDefinedVariablesWhenExperimentalFragmentVariablesIsFalse(): void
    {
        $this->expectException(SyntaxError::class);
        Parser::parse('fragment a($v: Boolean = false) on t { f(v: $v) }', ['experimentalFragmentVariables' => false]);
    }

    // Describe: parseValue

    /** @see it('contains location information that only stringifys start/end') */
    public function testContainsLocationInformationThatOnlyStringifysStartEnd(): void
    {
        $source = new Source('{ id }');
        $result = Parser::parse($source);
        $location = $result->loc;

        self::assertInstanceOf(Location::class, $location);
        self::assertSame(['start' => 0, 'end' => 6], $location->toArray());
    }

    /** @see it('contains references to source') */
    public function testContainsReferencesToSource(): void
    {
        $source = new Source('{ id }');
        $result = Parser::parse($source);
        $location = $result->loc;

        self::assertInstanceOf(Location::class, $location);
        self::assertEquals($source, $location->source);
    }

    // Describe: parseType

    /** @see it('contains references to start and end tokens') */
    public function testContainsReferencesToStartAndEndTokens(): void
    {
        $source = new Source('{ id }');
        $result = Parser::parse($source);

        $location = $result->loc;
        self::assertInstanceOf(Location::class, $location);

        $startToken = $location->startToken;
        self::assertInstanceOf(Token::class, $startToken);
        self::assertSame('<SOF>', $startToken->kind);

        $endToken = $location->endToken;
        self::assertInstanceOf(Token::class, $endToken);
        self::assertSame('<EOF>', $endToken->kind);
    }

    /** @see it('parses null value') */
    public function testParsesNullValues(): void
    {
        self::assertArrayEquals(
            [
                'loc' => ['start' => 0, 'end' => 4],
                'kind' => NodeKind::NULL,
            ],
            Parser::parseValue('null')->toArray()
        );
    }

    /** @see it('parses list values') */
    public function testParsesListValues(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::LST,
                'loc' => ['start' => 0, 'end' => 11],
                'values' => [
                    [
                        'kind' => NodeKind::INT,
                        'loc' => ['start' => 1, 'end' => 4],
                        'value' => '123',
                    ],
                    [
                        'kind' => NodeKind::STRING,
                        'loc' => ['start' => 5, 'end' => 10],
                        'value' => 'abc',
                        'block' => false,
                    ],
                ],
            ],
            Parser::parseValue('[123 "abc"]')->toArray()
        );
    }

    /** @see it('parses well known types') */
    public function testParsesWellKnownTypes(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::NAMED_TYPE,
                'loc' => ['start' => 0, 'end' => 6],
                'name' => [
                    'kind' => NodeKind::NAME,
                    'loc' => ['start' => 0, 'end' => 6],
                    'value' => 'String',
                ],
            ],
            Parser::parseType('String')->toArray()
        );
    }

    /** @see it('parses custom types') */
    public function testParsesCustomTypes(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::NAMED_TYPE,
                'loc' => ['start' => 0, 'end' => 6],
                'name' => [
                    'kind' => NodeKind::NAME,
                    'loc' => ['start' => 0, 'end' => 6],
                    'value' => 'MyType',
                ],
            ],
            Parser::parseType('MyType')->toArray()
        );
    }

    /** @see it('parses list types') */
    public function testParsesListTypes(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::LIST_TYPE,
                'loc' => ['start' => 0, 'end' => 8],
                'type' => [
                    'kind' => NodeKind::NAMED_TYPE,
                    'loc' => ['start' => 1, 'end' => 7],
                    'name' => [
                        'kind' => NodeKind::NAME,
                        'loc' => ['start' => 1, 'end' => 7],
                        'value' => 'MyType',
                    ],
                ],
            ],
            Parser::parseType('[MyType]')->toArray()
        );
    }

    /** @see it('parses non-null types') */
    public function testParsesNonNullTypes(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::NON_NULL_TYPE,
                'loc' => ['start' => 0, 'end' => 7],
                'type' => [
                    'kind' => NodeKind::NAMED_TYPE,
                    'loc' => ['start' => 0, 'end' => 6],
                    'name' => [
                        'kind' => NodeKind::NAME,
                        'loc' => ['start' => 0, 'end' => 6],
                        'value' => 'MyType',
                    ],
                ],
            ],
            Parser::parseType('MyType!')->toArray()
        );
    }

    /** @see it('parses nested types') */
    public function testParsesNestedTypes(): void
    {
        self::assertArrayEquals(
            [
                'kind' => NodeKind::LIST_TYPE,
                'loc' => ['start' => 0, 'end' => 9],
                'type' => [
                    'kind' => NodeKind::NON_NULL_TYPE,
                    'loc' => ['start' => 1, 'end' => 8],
                    'type' => [
                        'kind' => NodeKind::NAMED_TYPE,
                        'loc' => ['start' => 1, 'end' => 7],
                        'name' => [
                            'kind' => NodeKind::NAME,
                            'loc' => ['start' => 1, 'end' => 7],
                            'value' => 'MyType',
                        ],
                    ],
                ],
            ],
            Parser::parseType('[MyType!]')->toArray()
        );
    }

    public function testPartiallyParsesSource(): void
    {
        self::assertSame(
            'Foo',
            Parser::name('Foo')->value
        );

        self::assertSame(
            'Foo',
            Parser::objectTypeDefinition('type Foo { name: String }')->name->value
        );

        self::assertInstanceOf(
            VariableNode::class,
            Parser::valueLiteral('$foo')
        );

        self::assertCount(
            1,
            Parser::argumentsDefinition('(foo: Int!)')
        );

        self::assertCount(
            2,
            Parser::directiveLocations('| INPUT_OBJECT | OBJECT')
        );

        self::assertCount(
            2,
            Parser::implementsInterfaces('implements Foo & Bar')
        );

        self::assertCount(
            2,
            Parser::unionMemberTypes('= | Foo | Bar')
        );

        $this->expectException(SyntaxError::class);
        Parser::constValueLiteral('$foo');
    }

    public function testRejectsDeeplyNestedLists(): void
    {
        $depth = 257;
        $query = '{ field(arg: ' . str_repeat('[', $depth) . '1' . str_repeat(']', $depth) . ') }';

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 256 exceeded');
        Parser::parse($query);
    }

    public function testRejectsDeeplyNestedObjects(): void
    {
        $depth = 257;
        $query = '{ field(arg: ' . str_repeat('{a:', $depth) . '1' . str_repeat('}', $depth) . ') }';

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 256 exceeded');
        Parser::parse($query);
    }

    public function testRejectsDeeplyNestedSelections(): void
    {
        $depth = 257;
        $query = str_repeat('{ a ', $depth) . str_repeat('}', $depth);

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 256 exceeded');
        Parser::parse($query);
    }

    public function testRejectsDeeplyNestedTypes(): void
    {
        $depth = 257;
        $query = 'query ($var: ' . str_repeat('[', $depth) . 'Int' . str_repeat(']', $depth) . ') { field }';

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 256 exceeded');
        Parser::parse($query);
    }

    public function testCustomRecursionLimit(): void
    {
        $depth = 6;
        $query = str_repeat('{ a ', $depth) . str_repeat('}', $depth);

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 5 exceeded');
        Parser::parse($query, ['recursionLimit' => 5]);
    }

    public function testRecursionLimitZeroDisablesCheck(): void
    {
        $depth = 500;
        $query = 'query ($var: ' . str_repeat('[', $depth) . 'Int' . str_repeat(']', $depth) . ') { field }';

        Parser::parse($query, ['recursionLimit' => 0]);
        $this->expectNotToPerformAssertions();
    }

    public function testQueryAtExactLimitPasses(): void
    {
        $depth = 5;
        $query = str_repeat('{ a ', $depth) . str_repeat('}', $depth);

        Parser::parse($query, ['recursionLimit' => $depth]);
        $this->expectNotToPerformAssertions();
    }

    public function testValueLiteralAtExactLimitPasses(): void
    {
        $depth = 5;
        $query = '{ field(arg: ' . str_repeat('[', $depth) . '1' . str_repeat(']', $depth) . ') }';

        Parser::parse($query, ['recursionLimit' => $depth + 2]);
        $this->expectNotToPerformAssertions();
    }

    public function testTypeReferenceAtExactLimitPasses(): void
    {
        $depth = 5;
        $query = 'query ($var: ' . str_repeat('[', $depth) . 'Int' . str_repeat(']', $depth) . ') { field }';

        Parser::parse($query, ['recursionLimit' => $depth + 2]);
        $this->expectNotToPerformAssertions();
    }

    public function testSiblingBranchesDontAccumulate(): void
    {
        $limit = 5;
        $innerSelection = str_repeat('{ a ', $limit - 1) . str_repeat('}', $limit - 1);
        $query = "{ a {$innerSelection} b {$innerSelection} }";

        Parser::parse($query, ['recursionLimit' => $limit]);
        $this->expectNotToPerformAssertions();
    }

    /** @see https://github.com/webonyx/graphql-php/security/advisories/GHSA-cm98-c8j7-cfgv */
    public function testRejectsDeepChainsOfFragmentSpreads(): void
    {
        $fragments = implode(' ', array_map(static fn (int $i): string => "fragment P{$i} on A { ...P" . ($i + 1) . ' }', range(0, 29999)));

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 256 exceeded');
        Parser::parse("{$fragments} fragment P30000 on A { f } { a { ...P0 } }");
    }

    public function testAddsUpRecursionDepthThroughFragmentSpreads(): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 5 exceeded');
        Parser::parse('{ a { ...F } } fragment F on T { b { ...G } } fragment G on T { c { d } }', ['recursionLimit' => 5]);
    }

    public function testFragmentSpreadsAtExactLimitPass(): void
    {
        Parser::parse('{ a { ...F } } fragment F on T { b { ...G } } fragment G on T { c { d } }', ['recursionLimit' => 6]);
        $this->expectNotToPerformAssertions();
    }

    public function testBoundsPathsThroughFragmentCycles(): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Recursion depth limit of 6 exceeded');
        Parser::parse('fragment F2 on T { ...F0 a { ...F1 } ...F0 x } fragment F1 on T { ...F2 a { ...F1 } x } fragment F0 on T { a { ...F2 } x } { ...F0 }', ['recursionLimit' => 6]);
    }

    public function testCountsFragmentDepthFromItsOwnSelectionSet(): void
    {
        Parser::parse('query Q { a { b { c { d } } } } { e { ...F } } fragment F on T { f }', ['recursionLimit' => 4]);
        $this->expectNotToPerformAssertions();
    }

    public function testLeavesFragmentCyclesToValidation(): void
    {
        Parser::parse('{ ...A } fragment A on T { ...B } fragment B on T { ...A }');
        $this->expectNotToPerformAssertions();
    }

    /** @see it('limit maximum number of tokens') */
    public function testLimitMaximumNumberOfTokens(): void
    {
        Parser::parse('{ foo }', ['maxTokens' => 3]);
        $this->expectSyntaxError(
            '{ foo }',
            'Document contains more than 2 tokens. Parsing aborted.',
            $this->loc(1, 7),
            ['maxTokens' => 2]
        );

        Parser::parse('{ foo(bar: "baz") }', ['maxTokens' => 8]);
        $this->expectSyntaxError(
            '{ foo(bar: "baz") }',
            'Document contains more than 7 tokens. Parsing aborted.',
            $this->loc(1, 19),
            ['maxTokens' => 7]
        );
    }

    public function testNoTokenLimitByDefault(): void
    {
        Parser::parse('{ ' . str_repeat('a ', 10000) . '}');
        $this->expectNotToPerformAssertions();
    }
}
