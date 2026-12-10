<?php declare(strict_types=1);

namespace GraphQL;

use GraphQL\Error\Error;
use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Complexity;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Executor\Executor;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\Executor\Promise\PromiseAdapter;
use GraphQL\Executor\Values;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Source;
use GraphQL\Type\Definition\Directive;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema as SchemaType;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\ValidationRule;

/**
 * This is the primary facade for fulfilling GraphQL operations.
 * See [related documentation](executing-queries.md).
 *
 * @phpstan-import-type ArgsMapper from Executor
 * @phpstan-import-type FieldResolver from Executor
 *
 * @phpstan-type RequestOptions array{
 *   noLocation?: bool,
 *   allowLegacySDLEmptyFields?: bool,
 *   allowLegacySDLImplementsInterfaces?: bool,
 *   experimentalFragmentVariables?: bool,
 *   recursionLimit?: int<0, max>,
 *   maxTokens?: int<1, max>|null,
 *   maxErrors?: int,
 *   maxFragmentWork?: int,
 *   maxFieldComparisonWork?: int,
 *   maxFieldConflicts?: int,
 *   maxCoercionErrors?: int,
 *   maxLookAheadFields?: int,
 *   maxQueryComplexity?: int,
 *   hideSuggestions?: bool,
 * }
 *
 * Combines the keys of ParserOptions in Parser, ValidationOptions in DocumentValidator and ExecutionOptions in Executor.
 * Each step reads its own keys, so steps may share a key name only when it means the same in each of them, as hideSuggestions does in validation and execution.
 *
 * @see \GraphQL\Tests\GraphQLTest
 */
class GraphQL
{
    /**
     * Executes graphql query.
     *
     * More sophisticated GraphQL servers, such as those which persist queries, may wish to separate the validation and execution phases to a static time tooling step, and a server runtime step.
     *
     * Available options:
     *
     * schema:
     *    The GraphQL type system to use when validating and executing a query.
     * source:
     *    A GraphQL language formatted string representing the requested operation.
     * rootValue:
     *    The value provided as the first argument to resolver functions on the top level type (e.g. the query object type).
     * contextValue:
     *    The context value is provided as an argument to resolver functions after field arguments.
     *    It is used to pass shared information useful at any point during executing this query, for example the currently logged in user and connections to databases or other services.
     *    If the passed object implements the `ScopedContext` interface, its `clone()` method will be called before passing the context down to a field.
     *    This allows passing information to child fields in the query tree without affecting sibling or parent fields.
     * variableValues:
     *    A mapping of variable name to runtime value to use for all variables defined in the requestString.
     * operationName:
     *    The name of the operation to use if requestString contains multiple possible operations.
     *    Can be omitted if requestString contains only one operation.
     * fieldResolver:
     *    A resolver function to use when one is not provided by the schema.
     *    If not provided, the default field resolver is used (which looks for a value on the source value with the field's name).
     * validationRules:
     *    A set of rules for query validation step.
     *    Default value is all available rules.
     *    Empty array would allow to skip query validation.
     *    This may be convenient for persisted queries which are validated before persisting and assumed valid during execution.
     * executionOptions:
     *    Options for parsing, validation and execution, see RequestOptions.
     *
     * @param string|DocumentNode $source
     * @param mixed $rootValue
     * @param mixed $contextValue
     * @param array<string, mixed>|null $variableValues
     * @param array<ValidationRule>|null $validationRules
     *
     * @phpstan-param RequestOptions $executionOptions
     *
     * @api
     *
     * @throws \Exception
     * @throws InvariantViolation
     */
    public static function executeQuery(
        SchemaType $schema,
        $source,
        $rootValue = null,
        $contextValue = null,
        ?array $variableValues = null,
        ?string $operationName = null,
        ?callable $fieldResolver = null,
        ?array $validationRules = null,
        array $executionOptions = []
    ): ExecutionResult {
        $promiseAdapter = new SyncPromiseAdapter();

        $promise = self::promiseToExecute(
            $promiseAdapter,
            $schema,
            $source,
            $rootValue,
            $contextValue,
            $variableValues,
            $operationName,
            $fieldResolver,
            $validationRules,
            $executionOptions
        );

        return $promiseAdapter->wait($promise);
    }

    /**
     * Same as executeQuery(), but requires PromiseAdapter and always returns a Promise.
     * Useful for Async PHP platforms.
     *
     * @param string|DocumentNode $source
     * @param mixed $rootValue
     * @param mixed $context
     * @param array<string, mixed>|null $variableValues
     * @param array<ValidationRule>|null $validationRules Defaults to using all available rules
     *
     * @phpstan-param RequestOptions $executionOptions
     *
     * @api
     *
     * @throws \Exception
     */
    public static function promiseToExecute(
        PromiseAdapter $promiseAdapter,
        SchemaType $schema,
        $source,
        $rootValue = null,
        $context = null,
        ?array $variableValues = null,
        ?string $operationName = null,
        ?callable $fieldResolver = null,
        ?array $validationRules = null,
        array $executionOptions = []
    ): Promise {
        try {
            $documentNode = $source instanceof DocumentNode
                ? $source
                : Parser::parse(new Source($source, 'GraphQL'), $executionOptions);

            $rules = $validationRules ?? DocumentValidator::allRules();
            $complexityRules = [];
            $hasComplexitySubclass = false;
            foreach ($rules as $key => $rule) {
                if (! $rule instanceof QueryComplexity) {
                    continue;
                }

                // Subclasses keep their overrides by staying in validation
                if (get_class($rule) === QueryComplexity::class && $rule->getMaxQueryComplexity() !== QueryComplexity::DISABLED) {
                    $complexityRules[] = $rule;
                    unset($rules[$key]);
                } else {
                    $hasComplexitySubclass = $hasComplexitySubclass || $rule->getMaxQueryComplexity() !== QueryComplexity::DISABLED;
                    $rule->setRawVariableValues($variableValues);
                    $rule->setMaxCoercionErrors($executionOptions['maxCoercionErrors'] ?? Values::DEFAULT_MAX_ERRORS);
                }
            }

            $maxQueryComplexity = self::maxQueryComplexity($complexityRules, $hasComplexitySubclass, $executionOptions);
            self::recordComplexity($complexityRules, 0);

            $validationErrors = DocumentValidator::validate($schema, $documentNode, $rules, null, $executionOptions);

            if ($validationErrors !== []) {
                return $promiseAdapter->createFulfilled(
                    new ExecutionResult(null, $validationErrors)
                );
            }

            if ($maxQueryComplexity !== 0) {
                [$complexityErrors, $complexity] = Complexity::calculate(
                    $schema,
                    $documentNode,
                    $variableValues,
                    $operationName,
                    ['maxQueryComplexity' => $maxQueryComplexity] + $executionOptions
                );
                self::recordComplexity($complexityRules, $complexity);

                if ($complexityErrors !== []) {
                    return $promiseAdapter->createFulfilled(
                        new ExecutionResult(null, $complexityErrors)
                    );
                }
            }

            return Executor::promiseToExecute(
                $promiseAdapter,
                $schema,
                $documentNode,
                $rootValue,
                $context,
                $variableValues,
                $operationName,
                $fieldResolver,
                null,
                $executionOptions
            );
        } catch (Error $e) {
            return $promiseAdapter->createFulfilled(
                new ExecutionResult(null, [$e])
            );
        }
    }

    /**
     * @param list<QueryComplexity> $complexityRules
     *
     * @phpstan-param RequestOptions $executionOptions
     *
     * @throws InvariantViolation
     */
    protected static function maxQueryComplexity(array $complexityRules, bool $hasComplexitySubclass, array $executionOptions): int
    {
        $optionLimit = $executionOptions['maxQueryComplexity'] ?? 0;
        if (
            $optionLimit !== 0
            && ($complexityRules !== [] || $hasComplexitySubclass)
        ) {
            throw new InvariantViolation('Limit query complexity either with the maxQueryComplexity execution option or with the QueryComplexity validation rule, not both.');
        }

        if ($complexityRules === []) {
            return $optionLimit;
        }

        return min(array_map(static fn (QueryComplexity $rule): int => $rule->getMaxQueryComplexity(), $complexityRules));
    }

    /**
     * TODO remove with the QueryComplexity rule in v16.
     *
     * @param list<QueryComplexity> $complexityRules
     */
    protected static function recordComplexity(array $complexityRules, int $complexity): void
    {
        if ($complexityRules === []) {
            return;
        }

        $record = \Closure::bind(static function (QueryComplexity $rule) use ($complexity): void {
            $rule->queryComplexity = $complexity;
        }, null, QueryComplexity::class);

        foreach ($complexityRules as $rule) {
            $record($rule);
        }
    }

    /**
     * Returns directives defined in GraphQL spec.
     *
     * @deprecated use {@see Directive::builtInDirectives()}
     *
     * @throws InvariantViolation
     *
     * @return array<string, Directive>
     *
     * @api
     */
    public static function getStandardDirectives(): array
    {
        return Directive::builtInDirectives();
    }

    /**
     * Returns built-in scalar types defined in GraphQL spec.
     *
     * @deprecated use {@see Type::builtInScalars()}
     *
     * @throws InvariantViolation
     *
     * @return array<string, ScalarType>
     *
     * @api
     */
    public static function getStandardTypes(): array
    {
        return Type::builtInScalars();
    }

    /**
     * Replaces standard types with types from this list (matching by name).
     *
     * Standard types not listed here remain untouched.
     *
     * @deprecated prefer per-schema scalar overrides via {@see \GraphQL\Type\SchemaConfig::$types} or {@see \GraphQL\Type\SchemaConfig::$typeLoader}
     *
     * @param array<string, ScalarType> $types
     *
     * @api
     *
     * @throws InvariantViolation
     */
    public static function overrideStandardTypes(array $types): void
    {
        Type::overrideStandardTypes($types);
    }

    /**
     * Returns standard validation rules implementing GraphQL spec.
     *
     * @return array<class-string<ValidationRule>, ValidationRule>
     *
     * @api
     */
    public static function getStandardValidationRules(): array
    {
        return DocumentValidator::defaultRules();
    }

    /**
     * Set default resolver implementation.
     *
     * @phpstan-param FieldResolver $fn
     *
     * @api
     */
    public static function setDefaultFieldResolver(callable $fn): void
    {
        Executor::setDefaultFieldResolver($fn);
    }

    /**
     * Set default args mapper implementation.
     *
     * @phpstan-param ArgsMapper $fn
     *
     * @api
     */
    public static function setDefaultArgsMapper(callable $fn): void
    {
        Executor::setDefaultArgsMapper($fn);
    }
}
