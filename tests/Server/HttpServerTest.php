<?php declare(strict_types=1);

namespace GraphQL\Tests\Server;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Executor\Executor;
use GraphQL\Executor\ExecutorImplementation;
use GraphQL\Executor\Promise\Adapter\ReactPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\Server\OperationParams;
use GraphQL\Server\ServerConfig;
use GraphQL\Server\StandardServer;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Utils\BuildSchema;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use React\Promise\Deferred;

final class HttpServerTest extends ServerTestCase
{
    /** @dataProvider provideResponseNegotiation */
    public function testResponseNegotiation(?string $accept, int $statusCode, string $mediaType): void
    {
        $executions = 0;
        $config = ServerConfig::create([
            'schema' => $this->buildSchema(),
            'graphqlOverHttp' => true,
            'context' => static function () use (&$executions) {
                ++$executions;

                return null;
            },
        ]);
        $headers = ['Content-Type' => 'application/json'];
        if ($accept !== null) {
            $headers['Accept'] = $accept;
        }

        $response = (new StandardServer($config))->processPsrRequest(
            new Request('POST', '/graphql', $headers, '{"query":"{ f1 }"}'),
            new Response(202, ['Vary' => 'Origin']),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $response);
        self::assertSame($statusCode, $response->getStatusCode());
        self::assertSame("{$mediaType}; charset=utf-8", $response->getHeaderLine('Content-Type'));
        self::assertSame('Origin, Accept', $response->getHeaderLine('Vary'));
        self::assertSame($statusCode === 200 ? 1 : 0, $executions);
        self::assertSame(
            $statusCode === 200
                ? ['data' => ['f1' => 'f1']]
                : ['errors' => [['message' => 'No acceptable response media type.']]],
            json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    /** @phpstan-return \Generator<string, array{?string, int, string}> */
    public static function provideResponseNegotiation(): \Generator
    {
        yield 'missing Accept' => [null, 200, 'application/graphql-response+json'];
        yield 'empty Accept' => ['', 406, 'application/json'];
        yield 'modern client' => ['application/graphql-response+json', 200, 'application/graphql-response+json'];
        yield 'legacy client' => ['application/json', 200, 'application/json'];
        yield 'trailing semicolon' => ['application/json;', 200, 'application/json'];
        yield 'empty parameter before exclusion' => ['application/graphql-response+json; ;q=0, */*', 200, 'application/json'];
        yield 'parameter without a value' => ['application/json;charset', 406, 'application/json'];
        yield 'client quality preference' => ['application/graphql-response+json;q=0.5, application/json', 200, 'application/json'];
        yield 'client order for equal quality' => ['application/json, application/graphql-response+json', 200, 'application/json'];
        yield 'wildcard defaults to modern' => ['*/*', 200, 'application/graphql-response+json'];
        yield 'specific exclusion overrides wildcard' => ['application/graphql-response+json;q=0, application/*', 200, 'application/json'];
        yield 'exact range precedes parameterized wildcard' => ['application/graphql-response+json;q=0, application/*;charset=utf-8', 200, 'application/json'];
        yield 'UTF-8 parameter and case' => ['Application/GraphQL-Response+JSON; charset="UTF-8"', 200, 'application/graphql-response+json'];
        yield 'escaped charset character' => ['application/graphql-response+json; charset="utf\\-8"', 200, 'application/graphql-response+json'];
        yield 'unsupported JSON profile' => ['application/json;profile=x', 406, 'application/json'];
        yield 'unterminated quoted charset' => ['application/graphql-response+json; charset="utf-8', 406, 'application/json'];
        yield 'no acceptable type' => ['text/html', 406, 'application/json'];
        yield 'quoted comma is not a media range' => ['text/html; note="one,application/json,two"', 406, 'application/json'];
        yield 'escaped quote keeps commas quoted' => ['text/html; note="one\\",application/json,two"', 406, 'application/json'];
        yield 'escaped backslash before a real range' => ['text/html; note="one\\\\", application/json', 200, 'application/json'];
        yield 'all supported types excluded' => ['application/json;q=0, application/graphql-response+json;q=0, */*', 406, 'application/json'];
        yield 'unsupported charset' => ['application/graphql-response+json;charset=iso-8859-1', 406, 'application/json'];
        yield 'invalid quality is not accepted' => ['application/graphql-response+json;q=2', 406, 'application/json'];
    }

    public function testLegacyBehaviorRemainsTheDefault(): void
    {
        $server = new StandardServer(['schema' => $this->buildSchema()]);
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json', 'Accept' => 'text/html'], '{"query":"{ f1 }"}'),
            new Response(202),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(202, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertFalse($response->hasHeader('Vary'));
        self::assertSame('{"data":{"f1":"f1"}}', $response->getBody()->__toString());
    }

    /**
     * @dataProvider provideRequestFailures
     *
     * @phpstan-param list<array<string, mixed>>|null $expectedErrors
     */
    public function testRequestFailureStatus(
        Request $request,
        int $statusCode,
        ?string $allow,
        ?ServerConfig $config = null,
        ?array $expectedErrors = null,
        string $mediaType = 'application/graphql-response+json'
    ): void {
        $server = new StandardServer(($config ?? ServerConfig::create())
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));
        $response = $server->processPsrRequest($request, new Response(), Stream::create());

        self::assertInstanceOf(Response::class, $response);
        self::assertSame($statusCode, $response->getStatusCode());
        self::assertSame("{$mediaType}; charset=utf-8", $response->getHeaderLine('Content-Type'));
        self::assertSame($allow ?? '', $response->getHeaderLine('Allow'));
        $body = json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('data', $body);
        if ($expectedErrors === null) {
            self::assertNotEmpty($body['errors']);
        } else {
            self::assertSame($expectedErrors, $body['errors']);
        }
    }

    /**
     * @throws InvariantViolation
     *
     * @phpstan-return \Generator<string, array{
     *     Request,
     *     int,
     *     ?string,
     *     3?: ServerConfig|null,
     *     4?: list<array<string, mixed>>|null,
     *     5?: string
     * }>
     */
    public static function provideRequestFailures(): \Generator
    {
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
        yield 'document syntax' => [new Request('POST', '/graphql', $headers, '{"query":"{"}'), 400, null];
        yield 'validation' => [new Request('POST', '/graphql', $headers, '{"query":"{ missing }"}'), 422, null];
        yield 'validation respects a JSON preference when both types are accepted' => [
            new Request('POST', '/graphql', ['Content-Type' => 'application/json', 'Accept' => 'application/json, application/graphql-response+json;q=0.5'], '{"query":"{ missing }"}'),
            422,
            null,
            null,
            null,
            'application/json',
        ];
        yield 'operation selection' => [new Request('POST', '/graphql', $headers, '{"query":"query A {f1} query B {f1}"}'), 422, null];
        yield 'variable coercion' => [new Request('POST', '/graphql', $headers, '{"query":"query($v:String!){fieldWithArg(arg:$v)}"}'), 422, null];
        yield 'unsupported method' => [new Request('PUT', '/graphql', $headers, '{"query":"{f1}"}'), 405, 'GET, POST'];
        yield 'unsupported method without content type' => [new Request('DELETE', '/graphql'), 405, 'GET, POST'];
        yield 'unsupported method with malformed JSON' => [new Request('DELETE', '/graphql', $headers, '{'), 405, 'GET, POST'];
        yield 'missing content type' => [new Request('POST', '/graphql', ['Accept' => 'application/json'], '{"query":"{f1}"}'), 415, null];
        yield 'unsupported content type' => [new Request('POST', '/graphql', ['Content-Type' => 'image/png'], '{}'), 415, null];
        yield 'malformed JSON' => [new Request('POST', '/graphql', $headers, '{'), 400, null];
        yield 'batching disabled' => [new Request('POST', '/graphql', $headers, '[{"query":"{f1}"}]'), 422, null];
        yield 'context callback failure is masked' => [
            new Request('POST', '/graphql', $headers, '{"query":"{f1}"}'),
            500,
            null,
            ServerConfig::create()->setContext(static function (): void {
                throw new Error('Context could not be created.');
            }),
            [['message' => 'Internal server error']],
        ];
        yield 'filtered malformed JSON errors' => [
            new Request('POST', '/graphql', $headers, '{'),
            400,
            null,
            ServerConfig::create()->setErrorsHandler(static fn () => []),
            [['message' => 'GraphQL request failed.']],
        ];
        yield 'filtered validation errors' => [
            new Request('POST', '/graphql', $headers, '{"query":"{ missing }"}'),
            422,
            null,
            ServerConfig::create()->setErrorsHandler(static fn () => []),
            [['message' => 'GraphQL request failed.']],
        ];
        $formattedError = ['message' => 'Custom request error.', 'extensions' => ['code' => 'BAD_REQUEST']];
        yield 'formatted malformed JSON error' => [
            new Request('POST', '/graphql', $headers, '{'),
            400,
            null,
            ServerConfig::create()->setErrorFormatter(static fn () => $formattedError),
            [$formattedError],
        ];
        yield 'empty document is a syntax error' => [new Request('POST', '/graphql', $headers, '{"query":""}'), 400, null];
        yield 'legacy query alias is not a query' => [new Request('POST', '/graphql', $headers, '{"Query":"{f1}"}'), 422, null];
    }

    public function testBatchRequiresAnAcceptableJsonResponseBeforeExecution(): void
    {
        $executions = 0;
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true)
            ->setQueryBatching(true)
            ->setContext(static function () use (&$executions): void {
                ++$executions;
            }));
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json;q=0, */*',
            ], '[{"query":"{f1}"}]'),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(406, $response->getStatusCode());
        self::assertSame(0, $executions);
    }

    public function testHeadReturnsHeadersWithoutContent(): void
    {
        $server = new StandardServer(['schema' => $this->buildSchema(), 'graphqlOverHttp' => true]);
        $response = $server->processPsrRequest(new Request('HEAD', '/graphql'), new Response(), Stream::create());

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, POST', $response->getHeaderLine('Allow'));
        self::assertSame('', $response->getBody()->__toString());
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testPreParsedOperationsStillRespectTheHttpMethod(): void
    {
        $writes = 0;
        $server = new StandardServer([
            'schema' => $this->buildSchema(),
            'graphqlOverHttp' => true,
            'queryBatching' => true,
            'rootValue' => [
                'm1' => static function () use (&$writes): array {
                    ++$writes;

                    return ['result' => 'ok'];
                },
            ],
        ]);
        $operation = OperationParams::create(['query' => 'mutation { m1 { result } }']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        foreach ([$operation, [$operation]] as $body) {
            ob_start();
            $server->handleRequest($body);
            ob_end_clean();
            self::assertSame(405, http_response_code());
        }

        $_SERVER['REQUEST_METHOD'] = 'HEAD';
        ob_start();
        $server->handleRequest($operation);
        self::assertSame('', ob_get_clean());
        self::assertSame(405, http_response_code());
        self::assertSame(0, $writes);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        ob_start();
        $server->handleRequest($operation);
        self::assertSame('{"data":{"m1":{"result":"ok"}}}', ob_get_clean());
        self::assertSame(200, http_response_code());
    }

    public function testGetCannotExecuteAMutation(): void
    {
        $writes = 0;
        $schema = new Schema([
            'query' => new ObjectType(['name' => 'Query', 'fields' => ['value' => Type::string()]]),
            'mutation' => new ObjectType([
                'name' => 'Mutation',
                'fields' => [
                    'write' => [
                        'type' => Type::int(),
                        'resolve' => static function () use (&$writes): int {
                            return ++$writes;
                        },
                    ],
                ],
            ]),
        ]);
        $server = new StandardServer(ServerConfig::create()->setSchema($schema)->setGraphQLOverHttp(true));
        $get = $server->processPsrRequest(
            new Request('GET', '/graphql?query=mutation%7Bwrite%7D'),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $get);
        self::assertSame(405, $get->getStatusCode());
        self::assertSame('POST', $get->getHeaderLine('Allow'));
        self::assertSame(0, $writes);

        $post = $server->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json'], '{"query":"mutation{write}"}'),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $post);
        self::assertSame(200, $post->getStatusCode());
        self::assertSame('{"data":{"write":1}}', $post->getBody()->__toString());
    }

    /** @dataProvider provideErrorFiltering */
    public function testNullExecutionDataIsNotARequestFailure(bool $filterErrors): void
    {
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'required' => [
                        'type' => Type::nonNull(Type::string()),
                        'resolve' => static fn () => null,
                    ],
                ],
            ]),
        ]);
        $config = ServerConfig::create()->setSchema($schema)->setGraphQLOverHttp(true);
        if ($filterErrors) {
            $config->setErrorsHandler(static fn () => []);
        }

        $response = (new StandardServer($config))->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json'], '{"query":"{ required }"}'),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        $body = json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('data', $body);
        self::assertNull($body['data']);
        self::assertSame(
            $filterErrors ? 'GraphQL request failed.' : 'Internal server error',
            $body['errors'][0]['message']
        );
    }

    /** @return \Generator<string, array{bool}> */
    public static function provideErrorFiltering(): \Generator
    {
        yield 'default masking' => [false];
        yield 'custom filtering preserves a well-formed result' => [true];
    }

    /** @dataProvider provideCustomExecutorOutcomes */
    public function testCustomExecutorOutcomeReachesHttpResponse(bool $reject, int $status, string $body): void
    {
        $adapter = new ReactPromiseAdapter();
        $result = $reject
            ? $adapter->createRejected(new \RuntimeException('Execution service unavailable.'))
            : $adapter->createFulfilled(new ExecutionResult(null, [new Error('A field failed.')], [], true));
        $previousFactory = Executor::getImplementationFactory();
        Executor::setImplementationFactory(static fn () => new class($result) implements ExecutorImplementation {
            private Promise $result;

            public function __construct(Promise $result)
            {
                $this->result = $result;
            }

            public function doExecute(): Promise
            {
                return $this->result;
            }
        });

        try {
            $server = new StandardServer(ServerConfig::create()
                ->setSchema($this->buildSchema())
                ->setGraphQLOverHttp(true)
                ->setPromiseAdapter($adapter));
            $promise = $server->processPsrRequest(
                new Request('GET', '/graphql?query=%7Bf1%7D'),
                new Response(),
                Stream::create()
            );
        } finally {
            Executor::setImplementationFactory($previousFactory);
        }

        self::assertInstanceOf(Promise::class, $promise);
        $response = null;
        $promise->then(static function ($resolved) use (&$response): void {
            $response = $resolved;
        });

        /** @var Response|null $response The promise callback sets this value. */
        self::assertInstanceOf(Response::class, $response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($body, $response->getBody()->__toString());
    }

    /** @return \Generator<string, array{bool, int, string}> */
    public static function provideCustomExecutorOutcomes(): \Generator
    {
        yield 'null after execution' => [false, 200, '{"errors":[{"message":"A field failed."}],"data":null}'];
        yield 'rejected execution promise' => [true, 500, '{"errors":[{"message":"Internal server error"}]}'];
    }

    public function testEmptyExecutionDataIsAnObject(): void
    {
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json'], '{"query":"{ f1 @skip(if: true) }"}'),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data":{}}', $response->getBody()->__toString());
    }

    public function testPsrServerRequestUsesRawJsonInsteadOfParsedBody(): void
    {
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));
        $request = (new ServerRequest(
            'POST',
            '/graphql',
            ['Content-Type' => 'application/json'],
            '{"query":"{f1}","variables":{"0":"ignored"},"extensions":null,"operationName":null}'
        ))->withParsedBody(['query' => '{ missing }']);
        $response = $server->processPsrRequest($request, new Response(), Stream::create());

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data":{"f1":"f1"}}', $response->getBody()->__toString());
    }

    public function testPersistedQueryLoaderSelectsTheDocumentForEachBatchEntry(): void
    {
        $loaded = [];
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true)
            ->setQueryBatching(true)
            ->setPersistedQueryLoader(static function (string $id, OperationParams $params) use (&$loaded): string {
                $loaded[] = [$id, $params->query];

                return '{ loaded: f1 }';
            }));
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json'], <<<'JSON'
                [
                    {"queryId":"one"},
                    {"documentId":"two","query":"{ missing }"},
                    {"id":"three"},
                    {"extensions":{"persistedQuery":{"version":1,"sha256Hash":"four"}}},
                    {"query":"{ f1 }"}
                ]
                JSON),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['one', null], ['two', '{ missing }'], ['three', null], ['four', null]], $loaded);
        $results = json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([['loaded' => 'f1'], ['loaded' => 'f1'], ['loaded' => 'f1'], ['loaded' => 'f1'], ['f1' => 'f1']], array_column($results, 'data'));
    }

    public function testGetChecksTheOperationReturnedByTheLoader(): void
    {
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true)
            ->setPersistedQueryLoader(static fn (string $id): string => 'mutation { m1 { result } }'));
        $response = $server->processPsrRequest(
            new Request('GET', '/graphql?queryId=write&query=%7Bf1%7D'),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeaderLine('Allow'));
    }

    public function testJsonListsCannotStandInForInputObjects(): void
    {
        $calls = 0;
        $server = new StandardServer([
            'schema' => BuildSchema::build('input Filter { tag: String, children: [Filter!] } type Query { search(filter: Filter!): Int }'),
            'graphqlOverHttp' => true,
            'rootValue' => [
                'search' => static function () use (&$calls): int {
                    return ++$calls;
                },
            ],
        ]);
        $query = 'query ($f: Filter!) { search(filter: $f) }';
        foreach (['[]', '{"children":[[]]}'] as $input) {
            $response = $server->processPsrRequest(
                new Request('POST', '/graphql', ['Content-Type' => 'application/json'], '{"query":"' . $query . '","variables":{"f":' . $input . '}}'),
                new Response(),
                Stream::create()
            );
            self::assertInstanceOf(Response::class, $response);
            self::assertSame(422, $response->getStatusCode());
            self::assertStringContainsString('to be an object', $response->getBody()->__toString());
            self::assertSame(0, $calls);
        }

        $response = $server->processPsrRequest(
            new Request('GET', '/graphql?' . http_build_query(['query' => $query, 'variables' => '{"f":{"children":[{},{"children":[]}]}}'])),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Response::class, $response);
        self::assertSame('{"data":{"search":1}}', $response->getBody()->__toString());
    }

    public function testPreParsedOperationsStillValidateParameters(): void
    {
        $server = new StandardServer(['schema' => $this->buildSchema(), 'graphqlOverHttp' => true]);
        $result = $server->executeRequest(OperationParams::create(['query' => '{ f1 }', 'variables' => 'invalid']));
        self::assertInstanceOf(ExecutionResult::class, $result);
        self::assertStringContainsString('parameter "variables"', $result->errors[0]->getMessage());
    }

    public function testGetIgnoresUnknownParameterNamesWithoutReplacingTheQuery(): void
    {
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));
        $response = $server->processPsrRequest(
            new Request('GET', '/graphql?query=%7Bf1%7D&%20query=%7Bmissing%7D&query%5B%5D=%7Bmissing%7D'),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"data":{"f1":"f1"}}', $response->getBody()->__toString());
    }

    public function testBatchReturnsOrderedResultsWithIndividualErrors(): void
    {
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setQueryBatching(true)
            ->setGraphQLOverHttp(true));
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', [
                'Content-Type' => 'application/json',
                'Accept' => 'application/graphql-response+json, application/json',
            ], '[{"query":"{ first: f1 }"},{"query":"{ missing }"},{"query":"{ last: f1 }"}]'),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $body = json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(3, $body);
        self::assertSame(['data' => ['first' => 'f1']], $body[0]);
        self::assertArrayNotHasKey('data', $body[1]);
        self::assertSame('Cannot query field "missing" on type "Query".', $body[1]['errors'][0]['message']);
        self::assertSame(['data' => ['last' => 'f1']], $body[2]);
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testHandleRequestAcceptsPreParsedBatch(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setQueryBatching(true)
            ->setGraphQLOverHttp(true));

        ob_start();
        $server->handleRequest([OperationParams::create(['query' => '{f1}'])]);
        $body = ob_get_clean();

        self::assertSame(200, http_response_code());
        self::assertSame('[{"data":{"f1":"f1"}}]', $body);
    }

    /** @dataProvider provideRejectedBatches */
    public function testRejectsBatchBeforeExecutingAnyOperation(string $body, bool $batching): void
    {
        $calls = 0;
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setQueryBatching($batching)
            ->setGraphQLOverHttp(true)
            ->setPersistedQueryLoader(static function () use (&$calls): string {
                ++$calls;

                return '{ f1 }';
            })
            ->setContext(static function () use (&$calls): void {
                ++$calls;
            }));
        $response = $server->processPsrRequest(
            new Request('POST', '/graphql', ['Content-Type' => 'application/json'], $body),
            new Response(),
            Stream::create()
        );

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, $calls);
        $error = json_decode($response->getBody()->__toString(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['errors'], array_keys($error));
        self::assertNotEmpty($error['errors']);
    }

    /** @return \Generator<string, array{string, bool}> */
    public static function provideRejectedBatches(): \Generator
    {
        yield 'batching disabled' => ['[{"query":"{f1}"}]', false];
        yield 'empty batch' => ['[]', true];
        yield 'non-object entry' => ['[{"query":"{f1}"},[]]', true];
        yield 'invalid variables in a later entry' => ['[{"query":"{f1}"},{"query":"{f1}","variables":[]}]', true];
        yield 'conflicting identifiers' => ['[{"id":"a"},{"id":"b","queryId":"c"}]', true];
        yield 'non-string identifier' => ['[{"id":"a"},{"query":"{f1}","id":42}]', true];
        yield 'missing hash' => ['[{"id":"a"},{"extensions":{"persistedQuery":{}}}]', true];
        yield 'empty hash' => ['[{"id":"a"},{"extensions":{"persistedQuery":{"sha256Hash":""}}}]', true];
        yield 'invalid query with ID' => ['[{"id":"a"},{"id":"b","query":null}]', true];
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testGlobalGetRequestUsesStrictParameterValidation(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_ACCEPT'] = 'application/graphql-response+json';
        $_SERVER['QUERY_STRING'] = 'query=%7Bf1%7D&variables=%5B%5D';
        $_GET = ['query' => '{f1}', 'variables' => '[]'];
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));

        ob_start();
        $server->handleRequest();
        $body = ob_get_clean();

        self::assertSame(422, http_response_code());
        self::assertIsString($body);
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('data', $decoded);
        self::assertSame('The "variables" parameter must be an object', $decoded['errors'][0]['message']);
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testGlobalGetLoadsPersistedQueryWithVariables(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['QUERY_STRING'] = http_build_query([
            'extensions' => '{"persistedQuery":{"sha256Hash":"echo"}}',
            'variables' => '{"text":"hello"}',
        ]);
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true)
            ->setPersistedQueryLoader(static fn (string $id): string => $id === 'echo'
                ? 'query ($text: String!) { fieldWithArg(arg: $text) }'
                : '{ missing }'));
        ob_start();
        $server->handleRequest();
        self::assertSame('{"data":{"fieldWithArg":"hello"}}', ob_get_clean());
        self::assertSame(200, http_response_code());
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testGlobalGetPreservesRawParameterNames(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_ACCEPT'] = 'application/graphql-response+json';
        $_SERVER['QUERY_STRING'] = 'query=%7Bf1%7D&%20query=%7Bmissing%7D';
        parse_str($_SERVER['QUERY_STRING'], $_GET);
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true));

        ob_start();
        $server->handleRequest();
        $body = ob_get_clean();

        self::assertSame(200, http_response_code());
        self::assertSame('{"data":{"f1":"f1"}}', $body);
    }

    public function testNegotiationIsRetainedUntilAsyncExecutionCompletes(): void
    {
        $deferred = new Deferred();
        $schema = new Schema([
            'query' => new ObjectType([
                'name' => 'Query',
                'fields' => [
                    'value' => [
                        'type' => Type::string(),
                        'resolve' => static fn () => $deferred->promise(),
                    ],
                ],
            ]),
        ]);
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($schema)
            ->setPromiseAdapter(new ReactPromiseAdapter())
            ->setGraphQLOverHttp(true));

        $pending = $server->processPsrRequest(
            new Request('GET', '/graphql?query=%7Bvalue%7D', ['Accept' => 'application/json']),
            new Response(),
            Stream::create()
        );
        self::assertInstanceOf(Promise::class, $pending);
        $response = null;
        $pending->then(static function ($resolved) use (&$response): void {
            $response = $resolved;
        });
        self::assertNull($response);
        $deferred->resolve('done');

        /** @var Response|null $response The promise callback sets this value. */
        self::assertInstanceOf(Response::class, $response);
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('{"data":{"value":"done"}}', $response->getBody()->__toString());
    }

    /** @phpstan-return \Generator<string, array{?string, int}> */
    public static function provideGlobalRequestNegotiation(): \Generator
    {
        yield 'missing Accept' => [null, 200];
        yield 'empty Accept' => ['', 406];
        yield 'unsupported media type' => ['text/html', 406];
    }

    /**
     * @dataProvider provideGlobalRequestNegotiation
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testGlobalRequestNegotiation(?string $accept, int $statusCode): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        if ($accept === null) {
            unset($_SERVER['HTTP_ACCEPT']);
        } else {
            $_SERVER['HTTP_ACCEPT'] = $accept;
        }

        $executed = false;
        $server = new StandardServer(ServerConfig::create()
            ->setSchema($this->buildSchema())
            ->setGraphQLOverHttp(true)
            ->setContext(static function () use (&$executed): void {
                $executed = true;
            }));

        ob_start();
        $server->handleRequest(OperationParams::create(['query' => '{ f1 }']));
        $body = ob_get_clean();

        self::assertSame($statusCode, http_response_code());
        self::assertSame($statusCode === 200, $executed);
        self::assertSame(
            $statusCode === 200
                ? '{"data":{"f1":"f1"}}'
                : '{"errors":[{"message":"No acceptable response media type."}]}',
            $body
        );
    }
}
