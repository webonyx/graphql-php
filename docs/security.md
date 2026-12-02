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
When exceeded, the parser throws a `SyntaxError` before the PHP stack overflows.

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
`GraphQL::executeQuery()` parses without options, so parse the document yourself and pass the resulting `DocumentNode`.
`StandardServer` offers no way to set parser options.

## Query Complexity Analysis

This is a port of [Query Complexity Analysis in Sangria](https://sangria-graphql.github.io/learn#query-complexity-analysis).

Complexity analysis is a separate validation rule which calculates query complexity score before execution.
Every field in the query gets a default score 1 (including ObjectType nodes). Total complexity of the
query is the sum of all field scores. For example, the complexity of introspection query is **109**.

If this score exceeds a threshold, a query is not executed and an error is returned instead.

Complexity analysis is disabled by default. You may enable it by setting a maximum query complexity:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\DocumentValidator;

$rule = new QueryComplexity(100);
DocumentValidator::addRule($rule);

GraphQL::executeQuery(/*...*/);
```

This will set the rule globally. Alternatively, you can provide validation rules [per execution](executing-queries.md#custom-validation-rules).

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

### Complexity Without Variable Values

Evaluating `@include`/`@skip` and the arguments passed to **complexity** functions requires
the variable values of the operation. When those are not available, such as when validating
a manifest of persisted operations ahead of time, the rule can compute the worst-case
complexity instead of failing:

```php
use GraphQL\Validator\Rules\QueryComplexity;

$rule = new QueryComplexity(100);
$rule->assumeWorstCaseForUnprovidedVariables = true;
```

Variables that were not provided a value are then considered unknown:

- Fields with `@include(if: $var)` or `@skip(if: $var)` count as included,
  only literal `@include(if: false)` and `@skip(if: true)` exclude a field.
- Field arguments that depend on such a variable are omitted from the arguments passed to
  **complexity** functions, even when their definition has a default value, because the
  value used at runtime is unknown. Those functions should thus account for missing
  arguments, for example by using the worst case as a fallback: `$args['limit'] ?? 100`.

Variables that were provided a value are always used as given, and providing an invalid
value still results in an error.

## Limiting Query Depth

This is a port of [Limiting Query Depth in Sangria](https://sangria-graphql.github.io/learn#limiting-query-depth).

This is a simpler approach that limits the nesting depth a query can have.
For example, the depth of the default introspection query is **7**.

This rule is disabled by default. You may enable it by setting a maximum query depth:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules\QueryDepth;
use GraphQL\Validator\DocumentValidator;

$rule = new QueryDepth(10);
DocumentValidator::addRule($rule);

GraphQL::executeQuery(/*...*/);
```

This will set the rule globally. Alternatively, you can provide validation rules [per execution](executing-queries.md#custom-validation-rules).

## Disabling Introspection

[Introspection](https://graphql.org/learn/introspection) is a mechanism for fetching schema structure.
It is used by tools like GraphiQL for auto-completion, query validation, etc.

Introspection is enabled by default. It means that anybody can get a full description of your schema by
sending a special query containing meta fields **\_\_type** and **\_\_schema** .

If you are not planning to expose your API to the general public, it makes sense to disable this feature.

GraphQL PHP provides you separate validation rule which prohibits queries that contain
**\_\_type** or **\_\_schema** fields. To disable introspection, add following rule:

```php
use GraphQL\GraphQL;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\DocumentValidator;

$rule = new DisableIntrospection(DisableIntrospection::ENABLED);
DocumentValidator::addRule($rule);

GraphQL::executeQuery(/*...*/);
```

This will set the rule globally. Alternatively, you can provide validation rules [per execution](executing-queries.md#custom-validation-rules).
