<?php declare(strict_types=1);

namespace GraphQL\Server;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Executor\Promise\Promise;
use GraphQL\Server\Exception\BatchedQueriesAreNotSupported;
use GraphQL\Server\Exception\CannotReadBody;
use GraphQL\Server\Exception\GetMethodSupportsOnlyQueryOperation;
use GraphQL\Utils\Utils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * GraphQL server compatible with both: [express-graphql](https://github.com/graphql/express-graphql) and [Apollo Server](https://github.com/apollographql/graphql-server).
 * Usage Example:.
 *
 *     $server = new StandardServer([
 *       'schema' => $mySchema
 *     ]);
 *     $server->handleRequest();
 *
 * Or using [ServerConfig](class-reference.md#graphqlserverserverconfig) instance:
 *
 *     $config = GraphQL\Server\ServerConfig::create()
 *         ->setSchema($mySchema)
 *         ->setContext($myContext);
 *
 *     $server = new GraphQL\Server\StandardServer($config);
 *     $server->handleRequest();
 *
 * See [dedicated section in docs](executing-queries.md#using-server) for details.
 *
 * @see \GraphQL\Tests\Server\StandardServerTest
 */
class StandardServer
{
    protected ServerConfig $config;

    protected Helper $helper;

    /**
     * @param ServerConfig|array<string, mixed> $config
     *
     * @api
     *
     * @throws InvariantViolation
     */
    public function __construct($config)
    {
        if (is_array($config)) {
            $config = ServerConfig::create($config);
        }

        // @phpstan-ignore-next-line necessary until we can use proper union types
        if (! $config instanceof ServerConfig) {
            $safeConfig = Utils::printSafe($config);
            throw new InvariantViolation("Expecting valid server config, but got {$safeConfig}");
        }

        $this->config = $config;
        $this->helper = new Helper();
    }

    /**
     * Parses HTTP request, executes and emits response (using standard PHP `header` function and `echo`).
     *
     * When $parsedBody is not set, it uses PHP globals to parse a request.
     * It is possible to implement request parsing elsewhere (e.g. using framework Request instance) and then pass it to the server.
     *
     * See `executeRequest()` if you prefer to emit the response yourself (e.g. using the Response object of some framework).
     *
     * @param OperationParams|array<OperationParams> $parsedBody
     *
     * @api
     *
     * @throws \Exception
     * @throws InvariantViolation
     * @throws RequestError
     */
    public function handleRequest($parsedBody = null): void
    {
        if ($this->config->getGraphQLOverHttp()) {
            $response = $this->executeHttpRequest(
                $_SERVER['HTTP_ACCEPT'] ?? null,
                fn () => $parsedBody === null
                    ? $this->parseHttpRequest()
                    : $this->applyRequestMethod($parsedBody)
            );
            if ($response instanceof Promise) {
                $response->then(static function (HttpResponse $resolved): void {
                    $resolved->send();
                });
            } else {
                $response->send();
            }

            return;
        }

        $result = $this->executeRequest($parsedBody);
        $this->helper->sendResponse($result);
    }

    /**
     * A caller may parse the parameters outside the server.
     * The request method still determines whether the operation can write.
     *
     * @param OperationParams|array<OperationParams> $body
     *
     * @throws RequestError
     *
     * @return OperationParams|array<OperationParams>
     */
    protected function applyRequestMethod($body)
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if ($method === 'POST') {
            return $body;
        }

        if ($method !== 'GET') {
            throw HttpRequestError::unsupportedMethod($method);
        }

        if (is_array($body)) {
            throw new GetMethodSupportsOnlyQueryOperation('Batched requests require POST');
        }

        $operation = clone $body;
        $operation->readOnly = true;

        return $operation;
    }

    /**
     * Executes a GraphQL operation and returns an execution result (or promise when promise adapter is different from SyncPromiseAdapter).
     *
     * When $parsedBody is not set, it uses PHP globals to parse a request.
     * It is possible to implement request parsing elsewhere (e.g. using framework Request instance) and then pass it to the server.
     *
     * PSR-7 compatible method executePsrRequest() does exactly this.
     *
     * @param OperationParams|array<OperationParams> $parsedBody
     *
     * @throws \Exception
     * @throws InvariantViolation
     * @throws RequestError
     *
     * @return ExecutionResult|array<int, ExecutionResult>|Promise
     *
     * @api
     */
    public function executeRequest($parsedBody = null)
    {
        if ($parsedBody === null) {
            $parsedBody = $this->config->getGraphQLOverHttp()
                ? $this->parseHttpRequest()
                : $this->helper->parseHttpRequest();
        }

        if (is_array($parsedBody)) {
            if ($this->config->getGraphQLOverHttp()) {
                if (! $this->config->getQueryBatching()) {
                    throw new BatchedQueriesAreNotSupported('Batched queries are not supported by this server');
                }

                if ($parsedBody === []) {
                    throw new RequestError('A batch must contain at least one operation');
                }
            }

            return $this->helper->executeBatch($this->config, $parsedBody);
        }

        return $this->helper->executeOperation($this->config, $parsedBody);
    }

    /**
     * Executes PSR-7 request and fulfills PSR-7 response.
     *
     * See `executePsrRequest()` if you prefer to create response yourself (e.g. using specific JsonResponse instance of some framework).
     *
     * @throws \Exception
     * @throws \InvalidArgumentException
     * @throws \JsonException
     * @throws \RuntimeException
     * @throws InvariantViolation
     * @throws RequestError
     *
     * @return ResponseInterface|Promise
     *
     * @api
     */
    public function processPsrRequest(
        RequestInterface $request,
        ResponseInterface $response,
        StreamInterface $writableBodyStream
    ) {
        if ($this->config->getGraphQLOverHttp()) {
            $result = $this->executeHttpRequest(
                $request->hasHeader('Accept')
                    ? $request->getHeaderLine('Accept')
                    : null,
                fn () => $this->parseHttpPsrRequest($request)
            );

            $head = $request->getMethod() === 'HEAD';
            $respond = static fn (HttpResponse $resolved) => $resolved->toPsrResponse($response, $writableBodyStream, $head);

            return $result instanceof Promise
                ? $result->then($respond)
                : $respond($result);
        }

        $result = $this->executePsrRequest($request);

        return $this->helper->toPsrResponse($result, $response, $writableBodyStream);
    }

    /**
     * Executes GraphQL operation and returns execution result (or promise when promise adapter is different from SyncPromiseAdapter).
     *
     * @throws \Exception
     * @throws \JsonException
     * @throws InvariantViolation
     * @throws RequestError
     *
     * @return ExecutionResult|array<int, ExecutionResult>|Promise
     *
     * @api
     */
    public function executePsrRequest(RequestInterface $request)
    {
        $parsedBody = $this->config->getGraphQLOverHttp()
            ? $this->parseHttpPsrRequest($request)
            : $this->helper->parsePsrRequest($request);

        return $this->executeRequest($parsedBody);
    }

    /**
     * @throws RequestError
     *
     * @return OperationParams|non-empty-list<OperationParams>
     */
    protected function parseHttpRequest()
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $body = '';
        if ($method === 'POST') {
            $body = file_get_contents('php://input');
            if ($body === false) {
                throw new CannotReadBody('Cannot read request body.');
            }
        }

        $parser = new HttpRequestParser($this->config->getPersistedQueryLoader() !== null);

        return $parser->parse(
            $method,
            $_SERVER['CONTENT_TYPE'] ?? '',
            $body,
            $method === 'GET'
                ? $parser->parseQueryString($_SERVER['QUERY_STRING'] ?? '')
                : []
        );
    }

    /**
     * @throws RequestError
     *
     * @return OperationParams|non-empty-list<OperationParams>
     */
    protected function parseHttpPsrRequest(RequestInterface $request)
    {
        $parser = new HttpRequestParser($this->config->getPersistedQueryLoader() !== null);
        $method = $request->getMethod();

        return $parser->parse(
            $method,
            $request->getHeaderLine('Content-Type'),
            $method === 'POST'
                ? $request->getBody()->__toString()
                : '',
            $method === 'GET'
                ? $parser->parseQueryString($request->getUri()->getQuery())
                : []
        );
    }

    /**
     * @param callable(): (OperationParams|array<OperationParams>) $parse
     *
     * @return HttpResponse|Promise
     */
    protected function executeHttpRequest(?string $accept, callable $parse)
    {
        $helper = new HttpHelper();
        $mediaTypes = $helper->acceptableMediaTypes($accept);
        if ($mediaTypes === []) {
            return $helper->notAcceptable();
        }

        $errorResponse = function (\Throwable $error) use ($helper, $mediaTypes): HttpResponse {
            $serverFailure = ! $error instanceof RequestError;
            if ($serverFailure) {
                // A server-side failure can occur before GraphQL considers it a client-safe error.
                $error = new \RuntimeException($error->getMessage(), 0, $error);
            }

            $result = new ExecutionResult(null, [Error::createLocatedError($error)]);
            $this->helper->applyErrorHandling($this->config, $result);

            return $helper->createResponse($result, $mediaTypes, $serverFailure);
        };

        try {
            $parsedBody = $parse();
            if (is_array($parsedBody)
                && $parsedBody !== []
                && $this->config->getQueryBatching()
                && ! in_array(HttpHelper::JSON, $mediaTypes, true)
            ) {
                return $helper->notAcceptable();
            }

            $result = $this->executeRequest($parsedBody);
        } catch (\Throwable $error) {
            return $errorResponse($error);
        }

        return $result instanceof Promise
            ? $result->then(static fn ($resolved) => $helper->createResponse($resolved, $mediaTypes), $errorResponse)
            : $helper->createResponse($result, $mediaTypes);
    }
}
