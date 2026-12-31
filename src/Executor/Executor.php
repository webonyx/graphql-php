<?php declare(strict_types=1);

namespace GraphQL\Executor;

use GraphQL\Error\InvariantViolation;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Executor\Promise\Promise;
use GraphQL\Executor\Promise\PromiseAdapter;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Type\Definition\FieldDefinition;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Schema;
use GraphQL\Utils\Utils;

/**
 * Implements the "Evaluating requests" section of the GraphQL specification.
 *
 * @phpstan-type ArgsMapper callable(array<string, mixed>, FieldDefinition, FieldNode, mixed): mixed
 * @phpstan-type FieldResolver callable(mixed, array<string, mixed>, mixed, ResolveInfo): mixed
 * @phpstan-type ExecutionOptions array{
 *   maxCoercionErrors?: int,
 *   requireObjectInputs?: bool,
 *   maxLookAheadFields?: int,
 *   maxQueryComplexity?: int,
 * }
 * @phpstan-type ImplementationFactory callable(PromiseAdapter, Schema, DocumentNode, mixed, mixed, array<mixed>, ?string, callable, callable, ExecutionOptions): ExecutorImplementation
 *
 * - **maxCoercionErrors**:
 *   Variable coercion aborts with an additional error once it finds more errors than this.
 *   Defaults to 50.
 * - **requireObjectInputs**:
 *   Require `stdClass` for input objects in variables when JSON decoding preserves the distinction between objects and lists.
 *   Defaults to false so callers that decode objects as associative arrays can pass `[]` for `{}`.
 * - **maxLookAheadFields**:
 *   `ResolveInfo::getFieldSelection()`, `getFieldSelectionWithAliases()` and `lookAhead()` throw once they visit more fields, fragments and merged keys than this.
 *   Defaults to `ResolveInfo::MAX_LOOK_AHEAD_FIELDS`.
 * - **maxQueryComplexity**:
 *   `GraphQL::executeQuery()` and `GraphQL::promiseToExecute()` reject the operation to execute once its complexity exceeds this, see `Complexity::calculate()`.
 *   Defaults to 0, which disables the check.
 *
 * @see \GraphQL\Tests\Executor\ExecutorTest
 */
class Executor
{
    /**
     * @var callable
     *
     * @phpstan-var FieldResolver
     */
    protected static $defaultFieldResolver = [self::class, 'defaultFieldResolver'];

    /**
     * @var callable
     *
     * @phpstan-var ArgsMapper
     */
    protected static $defaultArgsMapper = [self::class, 'defaultArgsMapper'];

    protected static ?PromiseAdapter $defaultPromiseAdapter;

    /**
     * @var callable
     *
     * @phpstan-var ImplementationFactory
     */
    protected static $implementationFactory = [ReferenceExecutor::class, 'create'];

    /** @phpstan-return FieldResolver */
    public static function getDefaultFieldResolver(): callable
    {
        return self::$defaultFieldResolver;
    }

    /**
     * Set a custom default resolve function.
     *
     * @phpstan-param FieldResolver $fieldResolver
     */
    public static function setDefaultFieldResolver(callable $fieldResolver): void
    {
        self::$defaultFieldResolver = $fieldResolver;
    }

    /** @phpstan-return ArgsMapper */
    public static function getDefaultArgsMapper(): callable
    {
        return self::$defaultArgsMapper;
    }

    /** @phpstan-param ArgsMapper $argsMapper */
    public static function setDefaultArgsMapper(callable $argsMapper): void
    {
        self::$defaultArgsMapper = $argsMapper;
    }

    public static function getDefaultPromiseAdapter(): PromiseAdapter
    {
        return self::$defaultPromiseAdapter ??= new SyncPromiseAdapter();
    }

    /** Set a custom default promise adapter. */
    public static function setDefaultPromiseAdapter(?PromiseAdapter $defaultPromiseAdapter = null): void
    {
        self::$defaultPromiseAdapter = $defaultPromiseAdapter;
    }

    /** @phpstan-return ImplementationFactory */
    public static function getImplementationFactory(): callable
    {
        return self::$implementationFactory;
    }

    /**
     * Set a custom executor implementation factory.
     * It receives the execution options as its last argument.
     *
     * @phpstan-param ImplementationFactory $implementationFactory
     */
    public static function setImplementationFactory(callable $implementationFactory): void
    {
        self::$implementationFactory = $implementationFactory;
    }

    /**
     * Executes DocumentNode against given $schema.
     *
     * Always returns ExecutionResult and never throws.
     * All errors which occur during operation execution are collected in `$result->errors`.
     *
     * @param mixed $rootValue
     * @param mixed $contextValue
     * @param array<string, mixed>|null $variableValues
     *
     * @phpstan-param FieldResolver|null $fieldResolver
     * @phpstan-param ExecutionOptions $options
     *
     * @api
     *
     * @throws InvariantViolation
     */
    public static function execute(
        Schema $schema,
        DocumentNode $documentNode,
        $rootValue = null,
        $contextValue = null,
        ?array $variableValues = null,
        ?string $operationName = null,
        ?callable $fieldResolver = null,
        array $options = []
    ): ExecutionResult {
        $promiseAdapter = new SyncPromiseAdapter();

        $result = static::promiseToExecute(
            $promiseAdapter,
            $schema,
            $documentNode,
            $rootValue,
            $contextValue,
            $variableValues,
            $operationName,
            $fieldResolver,
            null,
            $options
        );

        return $promiseAdapter->wait($result);
    }

    /**
     * Same as execute(), but requires promise adapter and returns a promise which is always fulfilled with an instance of ExecutionResult and never rejected.
     *
     * Useful for async PHP platforms.
     *
     * @param mixed $rootValue
     * @param mixed $contextValue
     * @param array<string, mixed>|null $variableValues
     *
     * @phpstan-param FieldResolver|null $fieldResolver
     * @phpstan-param ArgsMapper|null $argsMapper
     * @phpstan-param ExecutionOptions $options
     *
     * @api
     */
    public static function promiseToExecute(
        PromiseAdapter $promiseAdapter,
        Schema $schema,
        DocumentNode $documentNode,
        $rootValue = null,
        $contextValue = null,
        ?array $variableValues = null,
        ?string $operationName = null,
        ?callable $fieldResolver = null,
        ?callable $argsMapper = null,
        array $options = []
    ): Promise {
        $executor = (self::$implementationFactory)(
            $promiseAdapter,
            $schema,
            $documentNode,
            $rootValue,
            $contextValue,
            $variableValues ?? [],
            $operationName,
            $fieldResolver ?? self::$defaultFieldResolver,
            $argsMapper ?? self::$defaultArgsMapper,
            $options,
        );

        return $executor->doExecute();
    }

    /**
     * If a resolve function is not given, then a default resolve behavior is used.
     * It takes the property of the root value of the same name as the field and returns it as the result.
     * If that property is a function, it returns the result of calling that function while passing along args and context.
     *
     * @param mixed $objectLikeValue
     * @param array<string, mixed> $args
     * @param mixed $contextValue
     *
     * @return mixed
     */
    public static function defaultFieldResolver($objectLikeValue, array $args, $contextValue, ResolveInfo $info)
    {
        $property = Utils::extractKey($objectLikeValue, $info->fieldName);

        return $property instanceof \Closure
            ? $property($objectLikeValue, $args, $contextValue, $info)
            : $property;
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param T $args
     *
     * @return T
     */
    public static function defaultArgsMapper(array $args): array
    {
        return $args;
    }
}
