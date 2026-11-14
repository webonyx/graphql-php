## Using Facade Method

Query execution is a complex process involving multiple steps, including query **parsing**, **validating** and finally **executing** against your [schema](schema-definition.md).

**graphql-php** provides a convenient facade for this process in class [`GraphQL\GraphQL`](class-reference.md#graphqlgraphql):

```php
use GraphQL\GraphQL;

$result = GraphQL::executeQuery(
    $schema,
    $queryString,
    $rootValue = null,
    $context = null,
    $variableValues = null,
    $operationName = null,
    $fieldResolver = null,
    $validationRules = null,
    $executionOptions = []
);
```

It returns an instance of [`GraphQL\Executor\ExecutionResult`](class-reference.md#graphqlexecutorexecutionresult) which can be easily converted to array:

```php
$serializableResult = $result->toArray();
```

Returned array contains **data** and **errors** keys, as described by the [GraphQL spec](https://spec.graphql.org/June2018/#sec-Response-Format).
This array is suitable for further serialization (e.g. using **json_encode**).
See also the section on [error handling and formatting](error-handling.md).

### Method arguments

Description of **executeQuery** method arguments:

| Argument         | Type                                                          | Notes                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ---------------- | ------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| schema           | [`GraphQL\Type\Schema`](class-reference.md#graphqltypeschema) | **Required.** Instance of your application [Schema](schema-definition.md)                                                                                                                                                                                                                                                                                                                                                                |
| queryString      | `string` or `GraphQL\Language\AST\DocumentNode`               | **Required.** Actual GraphQL query string to be parsed, validated and executed. If you parse query elsewhere before executing - pass corresponding AST document here to avoid new parsing.                                                                                                                                                                                                                                               |
| rootValue        | `mixed`                                                       | Any value that represents a root of your data graph. It is passed as the 1st argument to field resolvers of [Query type](schema-definition.md#query-and-mutation-types). Can be omitted or set to null if actual root values are fetched by Query type itself.                                                                                                                                                                           |
| context          | `mixed`                                                       | Any value that holds information shared between all field resolvers. Most often they use it to pass currently logged in user, locale details, etc.<br><br>It will be available as the 3rd argument in all field resolvers. (see section on [Field Definitions](type-definitions/object-types.md#field-configuration-options) for reference) **graphql-php** never modifies this value and passes it _as is_ to all underlying resolvers. |
| variableValues   | `array`                                                       | Map of variable values passed along with query string. See section on [query variables on official GraphQL website](https://graphql.org/learn/queries/#variables). Note that while variableValues must be an associative array, the values inside it can be nested using \stdClass if desired.                                                                                                                                           |
| operationName    | `string`                                                      | Allows the caller to specify which operation in queryString will be run, in cases where queryString contains multiple top-level operations.                                                                                                                                                                                                                                                                                              |
| fieldResolver    | `callable`                                                    | A resolver function to use when one is not provided by the schema. If not provided, the [default field resolver is used](data-fetching.md#default-field-resolver).                                                                                                                                                                                                                                                                       |
| validationRules  | `array`                                                       | A set of rules for query validation step. The default value is all available rules. Empty array would allow skipping query validation (may be convenient for persisted queries which are validated before persisting and assumed valid during execution), see [validation caching](#validation-caching)                                                                                                                                  |
| executionOptions | `array`                                                       | Options for parsing, validation and execution, see [request options](#request-options).                                                                                                                                                                                                                                                                                                                                                  |

### Request options

The **executionOptions** array configures how the library parses, validates and executes a request.
Each step reads its own keys:

| Step       | Options                                                                                            |
| ---------- | -------------------------------------------------------------------------------------------------- |
| Parsing    | `ParserOptions` in [`Parser`](class-reference.md#graphqllanguageparser)                            |
| Validation | `ValidationOptions` in [`DocumentValidator`](class-reference.md#graphqlvalidatordocumentvalidator) |
| Execution  | `ExecutionOptions` in [`Executor`](class-reference.md#graphqlexecutorexecutor)                     |

Parsing only applies when you pass the query as a `string`.
See [protection against malicious queries](security.md) for the limits these options set.

```php
use GraphQL\GraphQL;

GraphQL::executeQuery($schema, $query, null, null, $variables, null, null, null, [
    'maxTokens' => 2000,
    'maxErrors' => 50,
    'maxCoercionErrors' => 20,
]);
```

## Using Server

If you are building HTTP GraphQL API, you may prefer our Standard Server (compatible with [express-graphql](https://github.com/graphql/express-graphql)).
It supports more features out of the box, including parsing HTTP requests, producing a spec-compliant response; [batched queries](#query-batching); persisted queries.

Usage example (with plain PHP):

```php
use GraphQL\Server\StandardServer;

$server = new StandardServer([/* server options, see below */]);
$server->handleRequest(); // parses PHP globals and emits response
```

Server also supports [PSR-7 request/response interfaces](https://www.php-fig.org/psr/psr-7):

```php
use GraphQL\Server\StandardServer;
use GraphQL\Executor\ExecutionResult;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/** @var RequestInterface $psrRequest */
/** @var ResponseInterface $psrResponse */
/** @var StreamInterface $psrBodyStream */
$server = new StandardServer([/* server options, see below */]);
$psrResponse = $server->processPsrRequest($psrRequest, $psrResponse, $psrBodyStream);


// Alternatively create PSR-7 response yourself:

/** @var ExecutionResult|ExecutionResult[] $result */
$result = $server->executePsrRequest($psrRequest);
$jsonResult = json_encode($result, JSON_THROW_ON_ERROR);
$psrResponse = new SomePsr7ResponseImplementation($jsonResult );
```

PSR-7 is useful when you want to integrate the server into existing framework:

- [PSR-7 for Laravel](https://laravel.com/docs/requests#psr7-requests)
- [Symfony PSR-7 Bridge](https://symfony.com/doc/current/components/psr7.html)
- [Slim](https://www.slimframework.com/docs/v4/concepts/value-objects.html)
- [Laminas Mezzio](https://docs.mezzio.dev/mezzio)

### Server configuration options

| Argument             | Type                                                                        | Notes                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| -------------------- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| schema               | [`Schema`](class-reference.md#graphqltypeschema)                            | **Required.** Instance of your application [Schema](schema-definition.md)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| rootValue            | `mixed`                                                                     | Any value that represents a root of your data graph. It is passed as the 1st argument to field resolvers of [Query type](schema-definition.md#query-and-mutation-types). Can be omitted or set to null if actual root values are fetched by Query type itself.                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| context              | `mixed`                                                                     | Any value that holds information shared between all field resolvers. Most often they use it to pass currently logged in user, locale details, etc.<br><br>It will be available as the 3rd argument in all field resolvers. (see section on [Field Definitions](type-definitions/object-types.md#field-configuration-options) for reference) **graphql-php** never modifies this value and passes it _as is_ to all underlying resolvers.                                                                                                                                                                                                                                                       |
| fieldResolver        | `callable`                                                                  | A resolver function to use when one is not provided by the schema. If not provided, the [default field resolver is used](data-fetching.md#default-field-resolver).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| validationRules      | `array` or `callable`                                                       | A set of rules for query validation step. The default value is all available rules. The empty array would allow skipping query validation (may be convenient for persisted queries which are validated before persisting and assumed valid during execution), see [validation caching](#validation-caching).<br><br>Pass `callable` to return different validation rules for different queries (e.g. empty array for persisted query and a full list of rules for regular queries). When passed, it is expected to have the following signature: <br><br> **function ([OperationParams](class-reference.md#graphqlserveroperationparams) $params, DocumentNode $node, $operationType): array** |
| queryBatching        | `bool`                                                                      | Flag indicating whether this server supports query batching ([apollo-style](https://www.apollographql.com/blog/apollo-client/performance/query-batching)).<br><br> Defaults to **false**                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| debugFlag            | `int`                                                                       | Debug flags. See [docs on error debugging](error-handling.md#debugging-tools) (flag values are the same).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| persistedQueryLoader | `callable`                                                                  | A function which is called to fetch actual query when server encounters a **queryId**.<br><br> The server does not implement persistence part (which you will have to build on your own), but it allows you to execute queries which were persisted previously.<br><br> Expected function signature:<br> **function ($queryId, [OperationParams](class-reference.md#graphqlserveroperationparams) $params)** <br><br>Function is expected to return query **string** or parsed **DocumentNode** <br><br> [Read more about persisted queries](https://www.apollographql.com/blog/apollo-client/persisted-graphql-queries).                                                                      |
| errorFormatter       | `callable`                                                                  | Custom error formatter. See [error handling docs](error-handling.md#custom-error-handling-and-formatting).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| errorsHandler        | `callable`                                                                  | Custom errors handler. See [error handling docs](error-handling.md#custom-error-handling-and-formatting).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| promiseAdapter       | [`PromiseAdapter`](class-reference.md#graphqlexecutorpromisepromiseadapter) | Required for [Async PHP](data-fetching.md#async-php) only.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| executionOptions     | `array`                                                                     | Options for parsing, validation and execution, see [request options](#request-options).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |

#### Using config class

If you prefer fluid interface for config with autocomplete in IDE and static time validation, use [`GraphQL\Server\ServerConfig`](class-reference.md#graphqlserverserverconfig) instead of an array:

```php
use GraphQL\Server\ServerConfig;
use GraphQL\Server\StandardServer;

$config = ServerConfig::create()
    ->setSchema($schema)
    ->setErrorFormatter($myFormatter)
    ->setDebugFlag($debug)
;

$server = new StandardServer($config);
```

### GraphQL-over-HTTP

Support for the [September 2026 GraphQL-over-HTTP specification](https://http-spec.graphql.org/September2026/)
is opt-in, so existing server behavior stays unchanged:

```php
$config = ServerConfig::create()
    ->setSchema($schema)
    ->setGraphQLOverHttp(true);
```

The equivalent array option is `'graphqlOverHttp' => true`.
`handleRequest()` and `processPsrRequest()` negotiate `application/graphql-response+json` or `application/json` using the request's `Accept` header, including quality values and wildcards.
Without an `Accept` header, the server uses `application/graphql-response+json`.
An explicitly empty `Accept` header permits no media types and produces `406`.
Media type parameters constrain which representation matches, so a range such as `application/json;profile=x` does not match the unprofiled JSON response.
An unacceptable response media type produces `406` without executing the operation.
Negotiated responses include `Vary: Accept`.

Applications using `executeRequest()` or `executePsrRequest()` to build their own responses remain responsible for response negotiation.

In this mode, request failures use HTTP error status codes:

| Failure                                            | Status |
| -------------------------------------------------- | ------ |
| Malformed JSON or GraphQL document                 | `400`  |
| GET mutation or unsupported HTTP method            | `405`  |
| No acceptable response media type                  | `406`  |
| Missing or unsupported request media type          | `415`  |
| Invalid parameters, validation, or variable values | `422`  |
| Unexpected server failure before a result          | `500`  |

Responses with `405` include `Allow`.
HEAD responses have no body, including error responses.
When passing pre-parsed operations to `handleRequest()`, the HTTP method still applies.
GET permits a single query and batches require POST.
Completed execution uses `200`, including execution errors that return partial data or `data: null`.
The server uses `200` in place of the specification's [recommended `294` for partial success](https://http-spec.graphql.org/September2026/#sec-Partial-success) for compatibility with HTTP intermediaries.

Responses use the negotiated media type.
When a client accepts only `application/json`, successful responses use that media type and request-error responses use `application/graphql-response+json` per the specification's [legacy-client recommendation](https://http-spec.graphql.org/September2026/#sec-Body).

The HTTP serializer preserves `data: null` after execution.
When execution produces null data, custom executors must pass `true` for the `executed` argument of `ExecutionResult`.
The standalone `ExecutionResult::toArray()` behavior remains unchanged.
Custom error formatters and handlers still apply.
If the handler removes all errors when the protocol requires them, the response includes a generic error.
Unexpected exceptions and promise rejections while processing a request return `500` with a masked error by default.
Failures while formatting or writing the response still belong to the hosting application.

The new mode accepts GET URL parameters and POST `application/json` bodies in UTF-8.
The request must contain a string `query` unless the [persisted query extension](#persisted-queries) supplies the document.
Optional `operationName`, `variables`, and `extensions` follow the specification's method-specific encoding and type rules.
Unknown properties are ignored, and names are case-sensitive.
POST bodies must be JSON objects unless [query batching](#query-batching) is enabled.

PSR-7 server requests are decoded from their raw body, since `getParsedBody()` can lose the distinction between JSON objects and lists.
Nested JSON objects remain `stdClass` values.
GraphQL input coercion supports these, and custom scalar parsers should accept them as needed.

Subscriptions and transport extensions such as `QUERY` are outside this implementation.

The hosting application remains responsible for authentication, authorization, CORS, CSRF protection, and request size and time limits.
In particular, legacy form encodings can be browser “simple requests”, so use a complete CSRF policy.

#### Migrating an existing server

You can upgrade the library before switching clients.
Leave `graphqlOverHttp` disabled until clients can handle the following changes:

| Existing use                                    | When you enable `graphqlOverHttp`                                                                                                                                    |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Form fields or raw `application/graphql` bodies | Send POST with `Content-Type: application/json` and a JSON object such as `{"query":"{ viewer { id } }"}`.                                                           |
| Clients that assume HTTP `200`                  | Handle request failures with `4xx` or `5xx` and check `errors` even on `200`.                                                                                        |
| Batched requests                                | Keep `queryBatching` enabled and include `application/json` in `Accept`.                                                                                             |
| Persisted queries                               | Keep your `persistedQueryLoader` and use the exact parameter names below.                                                                                            |
| Custom scalar parsers                           | Accept nested JSON objects as `stdClass` and lists as arrays. An empty list `[]` is invalid for an input object; send `{}` instead.                                  |
| Frameworks that construct `OperationParams`     | Validate the original method, encoding and parameter types before conversion. `executeRequest()` still checks the PHP parameters but cannot reconstruct JSON shapes. |

#### Persisted queries

Setting a loader enables persisted queries as an extension for GET, POST and each entry in a POST batch.
Batching remains an independent option.

```php
$config = ServerConfig::create()
    ->setSchema($schema)
    ->setGraphQLOverHttp(true)
    ->setPersistedQueryLoader($loader)
    ->setQueryBatching(true);
```

Clients can send `{"queryId":"viewer"}` or supply `documentId`, `id` or `extensions.persistedQuery.sha256Hash`.
Each identifier must be a non-empty string and multiple identifiers must agree.
Without a loader these fields do not select a document and the client must send `query`.

The loader receives the identifier and `OperationParams` and returns the query string or a `DocumentNode`.
If a client also sends a `query` string, the loader can inspect it through `$params->query`.
Only the document returned by the loader executes, and GET still rejects mutations.
The application must verify any supplied document against its identifier before storing it.
The server does not register documents automatically.

## Query batching

Standard Server supports query batching ([apollo-style](https://www.apollographql.com/blog/apollo-client/performance/query-batching)).

With `graphqlOverHttp` enabled, set `queryBatching` to enable this extension and send a POST with a non-empty JSON array of request objects.
If batching is disabled, the array is empty, or any entry has invalid request parameters, the server returns `422` without executing any operation.
Enabled batches use `application/json`; if the request does not accept that representation, the server returns `406` before execution.
Accepted batches return `200` with an array of results in request order.
A GraphQL error in one operation does not cancel the others.
The server also supports trusted, non-empty arrays of pre-parsed `OperationParams` when batching is enabled.

One of the major benefits of Server over a sequence of **executeQuery()** calls is that [Deferred resolvers](data-fetching.md#solving-n1-problem) won't be isolated in queries.
So for example following batch will require single DB request (if user field is deferred):

```json
[
  {
    "query": "{user(id: 1) { id }}"
  },
  {
    "query": "{user(id: 2) { id }}"
  },
  {
    "query": "{user(id: 3) { id }}"
  }
]
```

To enable query batching, pass **queryBatching** option in server config:

```php
use GraphQL\Server\StandardServer;

$server = new StandardServer([
    'queryBatching' => true
]);
```

## Custom Validation Rules

Before execution, a query is validated using a set of standard rules defined by the GraphQL spec.
It is possible to override standard set of rules globally or per execution.

Add rules globally:

```php
use GraphQL\Validator\Rules;
use GraphQL\Validator\DocumentValidator;

// Add to standard set of rules globally:
DocumentValidator::addRule(new Rules\DisableIntrospection());
```

Custom rules per execution:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules;

$myValidationRules = array_merge(
    GraphQL::getStandardValidationRules(),
    [
        new Rules\QueryDepth(10),
        new Rules\DisableIntrospection()
    ]
);

$result = GraphQL::executeQuery(
    $schema,
    $queryString,
    $rootValue = null,
    $context = null,
    $variableValues = null,
    $operationName = null,
    $fieldResolver = null,
    $myValidationRules // <-- this will override global validation rules for this request
);
```

Or with a standard server:

```php
use GraphQL\Server\StandardServer;

$server = new StandardServer([
    'validationRules' => $myValidationRules
]);
```

## Validation Caching

To skip validating a query that already passed, cache the result and pass an empty array as validation rules.
graphql-php does not cache validation results itself, since your application knows cheaper cache keys and when they become stale.

Validation results depend on the schema, the query document, the validation rules and the validation options.
Build the cache key from all of them:

- the query string, or a persisted query ID that changes with its document, such as an automatic persisted query hash your server verifies
- which schema you validate against, in a version that also changes with its PHP code, such as its name and a deployment ID, since custom scalars validate literals in PHP
- a version of the configuration of your validation rules and validation options such as `maxFragmentWork`
- the installed version of graphql-php, since rules change between releases

Cache only successful validations.
Validate with the same options you execute with, since options such as `maxErrors` change the result.
Pass rules that depend on variables or on the request on every request, instead of an empty array.

Limit complexity with the `maxQueryComplexity` execution option, which applies even with an empty array of validation rules.
If you configured a limit on the deprecated `QueryComplexity` rule, remove it, as described in [query complexity analysis](security.md#query-complexity-analysis).

The examples use a [PSR-16](https://www.php-fig.org/psr/psr-16) cache as `$cache`:

```php
use Composer\InstalledVersions;
use GraphQL\Error\SyntaxError;
use GraphQL\Executor\ExecutionResult;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Validator\DocumentValidator;

$executionOptions = ['maxQueryComplexity' => 100];
$cacheKey = hash('sha256', implode("\n", [
    $schemaVersion,
    $validationRulesVersion,
    InstalledVersions::getVersion('webonyx/graphql-php'),
    $queryString,
]));
try {
    $document = Parser::parse($queryString, $executionOptions);
} catch (SyntaxError $error) {
    return new ExecutionResult(null, [$error]);
}

if (! $cache->has($cacheKey)) {
    $errors = DocumentValidator::validate($schema, $document, null, null, $executionOptions);
    if ($errors !== []) {
        return new ExecutionResult(null, $errors);
    }

    $cache->set($cacheKey, true);
}

$result = GraphQL::executeQuery($schema, $document, null, null, $variableValues, null, null, [], $executionOptions);
```

With a standard server, validate in the `validationRules` callable:

```php
use Composer\InstalledVersions;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Server\OperationParams;
use GraphQL\Server\ServerConfig;
use GraphQL\Validator\DocumentValidator;

$executionOptions = ['maxQueryComplexity' => 100];
$config = ServerConfig::create()
    ->setSchema($schema)
    ->setExecutionOptions($executionOptions)
    ->setValidationRules(static function (OperationParams $params, DocumentNode $document) use ($schema, $schemaVersion, $validationRulesVersion, $cache, $executionOptions): array {
        $cacheKey = hash('sha256', implode("\n", [
            $schemaVersion,
            $validationRulesVersion,
            InstalledVersions::getVersion('webonyx/graphql-php'),
            // The server executes the persisted query when a request has both
            $params->queryId !== null ? "id:{$params->queryId}" : "query:{$params->query}",
        ]));
        if ($cache->has($cacheKey)) {
            return [];
        }

        if (DocumentValidator::validate($schema, $document, null, null, $executionOptions) === []) {
            $cache->set($cacheKey, true);

            return [];
        }

        // Validates again to report the errors
        return DocumentValidator::allRules();
    });
```
