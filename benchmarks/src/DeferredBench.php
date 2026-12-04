<?php declare(strict_types=1);

namespace GraphQL\Benchmarks;

use GraphQL\Deferred;
use GraphQL\Executor\Promise\Adapter\SyncPromiseQueue;
use Tally\Attribute\Expected;
use Tally\Attribute\Warmup;

#[Warmup(1)]
class DeferredBench
{
    #[Expected(instructions: '5.333K', cycles: '12.26K', memory: '528B')]
    public function benchSingleDeferred(): void
    {
        new Deferred(static fn () => 'value');
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '18.73K', cycles: '24.51K', memory: '2.633KiB')]
    public function benchNestedDeferred(): void
    {
        new Deferred(static fn () => new Deferred(static fn () => null));
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '39.80K', cycles: '47.08K', memory: '4.203KiB')]
    public function benchChain5(): void
    {
        $deferred = new Deferred(static fn () => 'value');
        $deferred->then(static fn ($v) => $v)
            ->then(static fn ($v) => $v)
            ->then(static fn ($v) => $v)
            ->then(static fn ($v) => $v)
            ->then(static fn ($v) => $v);
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '658.5K', cycles: '695.0K', memory: '53.19KiB')]
    public function benchChain100(): void
    {
        $deferred = new Deferred(static fn () => 'value');
        $promise = $deferred;
        for ($i = 0; $i < 100; ++$i) {
            $promise = $promise->then(static fn ($v) => $v);
        }
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '4.169M', cycles: '4.350M', memory: '516.0KiB')]
    public function benchManyDeferreds(): void
    {
        $fn = static fn () => null;
        for ($i = 0; $i < 1000; ++$i) {
            new Deferred($fn);
        }
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '98.59M', cycles: '133.3M', memory: '10.49MiB')]
    public function benchManyNestedDeferreds(): void
    {
        for ($i = 0; $i < 5000; ++$i) {
            new Deferred(static fn () => new Deferred(static fn () => null));
        }
        SyncPromiseQueue::run();
    }

    #[Expected(instructions: '25.46M', cycles: '27.65M', memory: '2.759MiB')]
    public function bench1000Chains(): void
    {
        $promises = [];
        for ($i = 0; $i < 1000; ++$i) {
            $d = new Deferred(static fn () => $i);
            $promises[] = $d->then(static fn ($v) => $v)
                ->then(static fn ($v) => $v)
                ->then(static fn ($v) => $v);
        }
        SyncPromiseQueue::run();
    }
}
