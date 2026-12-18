## Protection Against Malicious Queries

GraphQL allows a large degree of dynamism and flexibility for clients to control what happens on the server during query execution.
Malicious clients may abuse this by sending very deep and complex queries whose execution exhausts server resources.

At a basic level, it is recommended to limit the resources a single HTTP request can use through PHP settings such as:

- [`max_execution_time`](https://www.php.net/manual/en/info.configuration.php#ini.max-execution-time)
- [`memory_limit`](https://www.php.net/manual/en/ini.core.php#ini.memory-limit)
- [`post_max_size`](https://www.php.net/manual/en/ini.core.php#ini.post-max-size)

In addition, graphql-php offers security mechanisms that are specific to GraphQL.

## Parser Recursion Limit

The parser uses recursive descent to handle nested structures such as selection sets, list values, and list types.
Without a depth limit, a deeply nested query can cause a PHP stack overflow (SIGSEGV) that cannot be caught.

By default, the parser limits recursion depth to **256**.
This is well above realistic queries (typically 10–20 levels deep) and far below the threshold that would crash PHP.

You can customize the limit through the `recursionLimit` parser option:

```php
use GraphQL\Language\Parser;

// Custom limit
$ast = Parser::parse($source, ['recursionLimit' => 128]);

// Disable the limit (not recommended for untrusted input)
$ast = Parser::parse($source, ['recursionLimit' => 0]);
```

The limit is shared across all recursive entry points (`parseSelectionSet`, `parseValueLiteral`, `parseTypeReference`).
A fragment spread counts like a field whose selection set is the selection set of the fragment.
This also protects validation and execution, which recurse once per fragment spread.
When exceeded, the parser throws a `SyntaxError` before the PHP stack overflows.
`GraphQL::executeQuery()` and `StandardServer` accept `recursionLimit` as a [request option](executing-queries.md#request-options) too.

## Parser Token Limit

Parser CPU and memory usage scales linearly with the number of tokens in a document.
Parsing happens before validation, so even an invalid document can use a lot of resources.

By default, the parser accepts documents of any size.
Limit the number of tokens through the `maxTokens` parser option:

```php
use GraphQL\Language\Parser;

$ast = Parser::parse($source, ['maxTokens' => 2000]);
```

When exceeded, the parser throws a `SyntaxError`.
`GraphQL::executeQuery()` and `StandardServer` accept `maxTokens` as a [request option](executing-queries.md#request-options) too.

## Validation Error Limit

Each validation error uses memory, so a document with many invalid fields can exhaust it.
By default, validation aborts after 100 errors and adds the error `Too many validation errors, error limit reached. Validation aborted.`.
To change the limit, pass the `maxErrors` option:

```php
use GraphQL\Validator\DocumentValidator;

$errors = DocumentValidator::validate($schema, $documentNode, null, null, ['maxErrors' => 50]);
```

`GraphQL::executeQuery()` and `StandardServer` accept `maxErrors` as a [request option](executing-queries.md#request-options) too.

## Validation Fragment Work Limit

Documents that reuse fragments across many operations make validation walk the same fragments again and again.
Checking for fragment cycles walks every fragment spread, and each cycle error carries the location of every spread of its cycle.
Validation counts this work and aborts once the work exceeds 50000, adding the error `Fragment work limit reached. Validation aborted.`.
To raise the limit, for example to validate a whole persisted query store at once, pass the `maxFragmentWork` option:

```php
use GraphQL\Validator\DocumentValidator;

$errors = DocumentValidator::validate($schema, $documentNode, null, null, ['maxFragmentWork' => 200000]);
```

`GraphQL::executeQuery()` and `StandardServer` accept `maxFragmentWork` as a [request option](executing-queries.md#request-options) too.

## Field Comparison Work Limit

To check that fields with the same response name can merge, validation compares pairs of fields and fragments, which grows quadratically with the document.
Validation counts this work and aborts once the work exceeds 1000000, adding the error `Field comparison work limit reached. Validation aborted.`.
It also aborts after 100 conflicting fields, adding the error `Field conflict limit reached. Validation aborted.`.
To change the limits, for example to accept documents that spread many fragments into each other, pass the `maxFieldComparisonWork` and `maxFieldConflicts` options:

```php
use GraphQL\Validator\DocumentValidator;

$errors = DocumentValidator::validate($schema, $documentNode, null, null, [
    'maxFieldComparisonWork' => 2000000,
    'maxFieldConflicts' => 50,
]);
```

`GraphQL::executeQuery()` and `StandardServer` accept `maxFieldComparisonWork` and `maxFieldConflicts` as [request options](executing-queries.md#request-options) too.

Comparisons nested deeper than 256 levels abort with `Field comparison depth limit reached. Validation aborted.`.

## Variable Coercion Error Limit

Each variable coercion error uses memory, so a variables payload with many invalid values can exhaust it.
By default, coercion aborts after 50 errors and adds the error `Too many errors processing variables, error limit reached. Execution aborted.`.
Each error message prints the invalid value in front of the reason, cut to 1000 characters.
The reason of a scalar or enum error still names the value in full.
To change the limit, pass the `maxCoercionErrors` execution option:

```php
use GraphQL\GraphQL;
use GraphQL\Server\ServerConfig;

GraphQL::executeQuery($schema, $query, null, null, $variables, null, null, null, ['maxCoercionErrors' => 20]);

ServerConfig::create()->setExecutionOptions(['maxCoercionErrors' => 20]);
```

The complexity analysis applies the same limit to its variable coercion.

## Look-Ahead Limit

`ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `lookAhead()` expand fragments of the query.
This can multiply the work a small document causes.
By default, they throw an `Error` once they visit more than `ResolveInfo::MAX_LOOK_AHEAD_FIELDS` (100000) fields, fragments and merged keys.
To change the limit, pass the `maxLookAheadFields` execution option:

```php
use GraphQL\GraphQL;
use GraphQL\Server\ServerConfig;

GraphQL::executeQuery($schema, $query, null, null, $variables, null, null, null, ['maxLookAheadFields' => 200000]);

ServerConfig::create()->setExecutionOptions(['maxLookAheadFields' => 200000]);
```

## Query Complexity Analysis

This is a port of [Query Complexity Analysis in Sangria](https://sangria-graphql.github.io/learn#query-complexity-analysis).

Complexity analysis calculates the complexity score of the operation to execute, after validation and before execution.
Every field in the query gets a default score 1 (including ObjectType nodes).
Total complexity of the query is the sum of all field scores.
For example, the complexity of introspection query is **109**.

If this score exceeds a threshold, a query is not executed and an error is returned instead.

Complexity analysis is disabled by default.
You may enable it by passing the `maxQueryComplexity` execution option:

```php
use GraphQL\GraphQL;
use GraphQL\Server\ServerConfig;

GraphQL::executeQuery($schema, $query, null, null, $variables, $operationName, null, null, ['maxQueryComplexity' => 100]);

ServerConfig::create()->setExecutionOptions(['maxQueryComplexity' => 100]);
```

To get the score, for example to charge it against a client's rate limit, or when you validate documents yourself, call `Complexity::calculate()`:

```php
use GraphQL\Executor\Complexity;

[$errors, $complexity] = Complexity::calculate($schema, $document, $variables, $operationName);
```

The `QueryComplexity` validation rule is deprecated.
`GraphQL::executeQuery()` and `StandardServer` still enforce its limit for the operation to execute, and `getQueryComplexity()` returns its score.
Setting both the rule and the `maxQueryComplexity` execution option throws an error.

To customize field score add **complexity** function to field definition:

```php
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Definition\ObjectType;

$type = new ObjectType([
    'name' => 'MyType',
    'fields' => [
        'someList' => [
            'type' => Type::listOf(Type::string()),
            'args' => [
                'limit' => [
                    'type' => Type::int(),
                    'defaultValue' => 10
                ]
            ],
            'complexity' => fn (int $childrenComplexity, array $args): int => $childrenComplexity * $args['limit'],
        ]
    ]
]);
```

The analysis does not call the **complexity** function when `$childrenComplexity` already exceeds the maximum, the query is rejected anyway.
The analysis counts a negative result as 0.
The function must return an `int` for every `$childrenComplexity` up to the maximum and every argument a client can send, for example by limiting `limit` to a range where the product does not overflow.

## Limiting Query Depth

This is a port of [Limiting Query Depth in Sangria](https://sangria-graphql.github.io/learn#limiting-query-depth).

This is a simpler approach that limits the nesting depth a query can have.
For example, the depth of the default introspection query is **7**.

This rule is disabled by default.
You may enable it by setting a maximum query depth:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\DocumentValidator;

$rule = new QueryDepth(10);
DocumentValidator::addRule($rule);

GraphQL::executeQuery(/*...*/);
```

This will set the rule globally.
Alternatively, you can provide validation rules [per execution](executing-queries.md#custom-validation-rules).

## Disabling Introspection

[Introspection](https://graphql.org/learn/introspection) is a mechanism for fetching schema structure.
It is used by tools like GraphiQL for auto-completion, query validation, etc.

Introspection is enabled by default.
It means that anybody can get a full description of your schema by sending a special query containing meta fields **\_\_type** and **\_\_schema** .

If you are not planning to expose your API to the general public, it makes sense to disable this feature.

GraphQL PHP provides you separate validation rule which prohibits queries that contain **\_\_type** or **\_\_schema** fields.
To disable introspection, add following rule:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\DocumentValidator;

$rule = new DisableIntrospection(DisableIntrospection::ENABLED);
DocumentValidator::addRule($rule);

GraphQL::executeQuery(/*...*/);
```

This will set the rule globally.
Alternatively, you can provide validation rules [per execution](executing-queries.md#custom-validation-rules).

### Hiding Suggestions

Disabling introspection does not hide every name in the schema.
Errors about unknown fields, arguments, types, input fields and enum values end with suggestions such as `Did you mean "name"?`, which reveal the names anybody guesses close enough.
To omit them, pass the `hideSuggestions` option:

```php
use GraphQL\GraphQL;
use GraphQL\Server\ServerConfig;
use GraphQL\Validator\DocumentValidator;

GraphQL::executeQuery($schema, $query, null, null, $variables, null, null, null, ['hideSuggestions' => true]);

ServerConfig::create()->setExecutionOptions(['hideSuggestions' => true]);

DocumentValidator::validate($schema, $documentNode, null, null, ['hideSuggestions' => true]);
```

Validation and variable coercion both read it, so the request options pass it to both steps.
