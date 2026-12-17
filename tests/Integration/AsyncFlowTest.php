<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Integration;

use KaririCode\Async\Core\Coroutine\AsyncRunner;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end integration tests exercising multiple subsystems together
 * without an EventLoop (synchronous fallback mode).
 */
#[CoversClass(AsyncRunner::class)]
#[CoversClass(Promise::class)]
#[CoversClass(PromiseAggregator::class)]
#[CoversClass(Deferred::class)]
final class AsyncFlowTest extends TestCase
{
    // ── Promise chains + Aggregator ───────────────────────────────

    public function testPromiseChainWithAggregator(): void
    {
        $aggregator = new PromiseAggregator();

        $promises = [
            Promise::resolved(1)->then(fn(int $v) => $v * 10),
            Promise::resolved(2)->then(fn(int $v) => $v * 10),
            Promise::resolved(3)->then(fn(int $v) => $v * 10),
        ];

        $result = $aggregator->all($promises)->wait();
        $this->assertSame([10, 20, 30], $result);
    }

    public function testCoroutineYieldingPromiseChains(): void
    {
        $promise = AsyncRunner::run(function () {
            $a = yield Promise::resolved(5)->then(fn(int $v) => $v + 1);
            $b = yield Promise::resolved(10)->then(fn(int $v) => $v + 2);
            self::assertIsInt($a);
            self::assertIsInt($b);

            return $a + $b; // 6 + 12 = 18
        });

        $this->assertSame(18, $promise->wait());
    }

    public function testCoroutineWithErrorRecovery(): void
    {
        $promise = AsyncRunner::run(function () {
            try {
                yield Promise::rejected(new \RuntimeException('API timeout'));

                return 'unreachable';
            } catch (\RuntimeException) {
                // Fallback path
                $cached = yield Promise::resolved('cached-data');

                return $cached;
            }
        });

        $this->assertSame('cached-data', $promise->wait());
    }

    // ── Deferred + Aggregator ─────────────────────────────────────

    public function testDeferredWithAllSettled(): void
    {
        $aggregator = new PromiseAggregator();

        $d1 = new Deferred();
        $d2 = new Deferred();

        $d1->resolve('success');
        $d2->reject(new \RuntimeException('fail'));

        $results = $aggregator->allSettled([$d1->promise, $d2->promise])->wait();

        $this->assertSame(['status' => 'fulfilled', 'value' => 'success'], $results[0]);
        $this->assertSame('rejected', $results[1]['status']);
    }

    // ── Complex chain: coroutine → aggregator → then ──────────────

    public function testCoroutineUsingAggregatorInternally(): void
    {
        $aggregator = new PromiseAggregator();

        $promise = AsyncRunner::run(function () use ($aggregator) {
            $results = yield $aggregator->all([
                Promise::resolved('alpha'),
                Promise::resolved('beta'),
                Promise::resolved('gamma'),
            ]);

            return $results;
        });

        $this->assertSame(['alpha', 'beta', 'gamma'], $promise->wait());
    }

    public function testNestedCoroutines(): void
    {
        $inner = fn() => AsyncRunner::run(function () {
            $x = yield Promise::resolved(7);
            self::assertIsInt($x);

            return $x * 3;
        });

        $outer = AsyncRunner::run(function () use ($inner) {
            $a = yield $inner();
            $b = yield Promise::resolved(2);
            self::assertIsInt($a);
            self::assertIsInt($b);

            return $a + $b; // 21 + 2 = 23
        });

        $this->assertSame(23, $outer->wait());
    }

    // ── Promise adoption (spec §2.3.2) ────────────────────────────

    public function testMultiLevelPromiseAdoption(): void
    {
        $innermost = new Deferred();
        $middle = new Deferred();
        $outer = new Deferred();

        $outer->resolve($middle->promise);
        $middle->resolve($innermost->promise);
        $innermost->resolve('deep value');

        $this->assertSame('deep value', $outer->promise->wait());
    }

    // ── Race + Coroutine ──────────────────────────────────────────

    public function testRaceInCoroutine(): void
    {
        $aggregator = new PromiseAggregator();

        $promise = AsyncRunner::run(function () use ($aggregator) {
            $winner = yield $aggregator->race([
                Promise::resolved('fast'),
                Promise::resolved('slow'),
            ]);

            self::assertIsString($winner);

            return 'winner: ' . $winner;
        });

        $this->assertSame('winner: fast', $promise->wait());
    }

    // ── any() with mixed outcomes ─────────────────────────────────

    public function testAnyInCoroutineWithMixedOutcomes(): void
    {
        $aggregator = new PromiseAggregator();

        $promise = AsyncRunner::run(function () use ($aggregator) {
            $result = yield $aggregator->any([
                Promise::rejected(new \RuntimeException('fail1')),
                Promise::rejected(new \RuntimeException('fail2')),
                Promise::resolved('only survivor'),
            ]);

            return $result;
        });

        $this->assertSame('only survivor', $promise->wait());
    }

    // ── Finally in chain ──────────────────────────────────────────

    public function testFinallyInFullChain(): void
    {
        $cleanupCalled = false;

        $result = Promise::resolved(10)
            ->then(fn(int $v) => $v + 5)
            ->then(fn(int $v) => $v * 2)
            ->finally(function () use (&$cleanupCalled) {
                $cleanupCalled = true;
            })
            ->wait();

        $this->assertSame(30, $result);
        $this->assertTrue($cleanupCalled);
    }
}
