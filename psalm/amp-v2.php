<?php declare(strict_types=1);

namespace Amp;

/**
 * @template-covariant TValue
 */
interface Promise
{
    /** @param callable(?\Throwable, mixed): void $onResolved */
    public function onResolve(callable $onResolved);
}

/**
 * @template TValue
 */
final class Deferred
{
    /** @return Promise<TValue> */
    public function promise(): Promise {}

    /** @param TValue|Promise<TValue> $value */
    public function resolve($value = null): void {}

    public function fail(\Throwable $reason): void {}
}

/**
 * @template-covariant TValue
 *
 * @implements Promise<TValue>
 */
final class Success implements Promise
{
    /** @param TValue $value */
    public function __construct($value = null) {}

    public function onResolve(callable $onResolved) {}
}

/**
 * @template-covariant TValue
 *
 * @implements Promise<TValue>
 */
final class Failure implements Promise
{
    public function __construct(\Throwable $exception) {}

    public function onResolve(callable $onResolved) {}
}

namespace Amp\Promise;

/**
 * @param array<\Amp\Promise<mixed>> $promises
 *
 * @return \Amp\Promise<array<mixed>>
 */
function all(array $promises): \Amp\Promise {}
