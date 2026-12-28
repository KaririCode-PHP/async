<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\EventLoop\Exception\LoopMisuseException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Promises on a real loop: handlers after the current code, waits in {main}
 * and in fibers (ADR-006), thenables (Promises/A+ §2.3.3) and the timed
 * factories.
 */
#[CoversClass(Promise::class)]
#[CoversClass(Deferred::class)]
final class PromiseOnTheLoopTest extends TestCase
{
    #[Test]
    public function handlersRunAfterTheCurrentCodeEvenOnASettledPromise(): void
    {
        $loop = new LoopDriver();
        $order = [];

        Promise::resolved('v', $loop)->then(static function () use (&$order): void {
            $order[] = 'handler';
        });
        $order[] = 'after then()';
        $loop->run();

        self::assertSame(['after then()', 'handler'], $order);
    }

    #[Test]
    public function waitInMainRunsTheLoopUntilThePromiseSettles(): void
    {
        $loop = new LoopDriver();
        /** @var Deferred<string> $deferred */
        $deferred = new Deferred($loop);
        $loop->delay(0.01, static fn() => $deferred->resolve('later'));

        self::assertSame('later', $deferred->promise->wait());
        self::assertFalse($loop->isRunning());
    }

    #[Test]
    public function waitInMainRethrowsALaterRejection(): void
    {
        $loop = new LoopDriver();
        $deferred = new Deferred($loop);
        $loop->delay(0.01, static fn() => $deferred->reject(new \RuntimeException('later failure')));

        $this->expectExceptionMessage('later failure');
        $deferred->promise->wait();
    }

    #[Test]
    public function waitInAFiberParksOnlyThatFiber(): void
    {
        $loop = new LoopDriver();
        /** @var Deferred<int> $deferred */
        $deferred = new Deferred($loop);
        $got = [];

        $fiber = new \Fiber(static function () use ($deferred, &$got): void {
            $got[] = $deferred->promise->wait();
        });
        $fiber->start();
        $got[] = 'main went on';
        $loop->delay(0.01, static fn() => $deferred->resolve(7));
        $loop->run();

        self::assertSame(['main went on', 7], $got);
        self::assertTrue($fiber->isTerminated());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aPromiseNobodySettlesCannotBeWaitedForInMain(): void
    {
        $promise = new Promise(loop: new LoopDriver());

        try {
            $promise->wait();
            self::fail('the loop ran out of work');
        } catch (LoopMisuseException $e) {
            self::assertSame(2003, $e->getCode(), 'kariricode/eventloop: the loop stopped before the wait was resumed');
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function waitingInsideALoopCallbackNeedsAFiber(): void
    {
        $loop = new LoopDriver();
        $promise = new Promise(loop: $loop);
        $codes = [];
        $loop->defer(static function () use ($promise, &$codes): void {
            try {
                $promise->wait();
            } catch (LoopMisuseException $e) {
                $codes[] = $e->getCode();
            }
        });
        $loop->run();

        self::assertSame([2002], $codes);
    }

    #[Test]
    public function aThenableIsAdoptedAndOnlyItsFirstSettlementCounts(): void
    {
        $thenable = new class {
            public function then(callable $onFulfilled, callable $onRejected): void
            {
                $onFulfilled('from thenable');
                $onRejected(new \RuntimeException('ignored'));
                $onFulfilled('ignored too');
            }
        };
        $promise = new Promise();

        $promise->resolve($thenable);

        self::assertSame('from thenable', $promise->wait());
    }

    #[Test]
    public function aThenableThatRejectsRejectsThePromise(): void
    {
        $thenable = new class {
            public function then(callable $onFulfilled, callable $onRejected): void
            {
                $onRejected(new \RuntimeException('thenable rejected'));
                $onFulfilled('ignored');
            }
        };
        $promise = new Promise();
        $promise->resolve($thenable);

        self::assertSame(PromiseState::Rejected, $promise->state);
        $this->expectExceptionMessage('thenable rejected');
        $promise->wait();
    }

    #[Test]
    public function aThenableThatThrowsRejectsUnlessItSettledFirst(): void
    {
        $throws = new class {
            public function then(): never
            {
                throw new \RuntimeException('then() threw');
            }
        };
        $settlesThenThrows = new class {
            public function then(callable $onFulfilled): never
            {
                $onFulfilled('settled first');

                throw new \RuntimeException('ignored');
            }
        };
        $rejected = new Promise();
        $fulfilled = new Promise();

        $rejected->resolve($throws);
        $fulfilled->resolve($settlesThenThrows);

        self::assertSame('settled first', $fulfilled->wait());
        $this->expectExceptionMessage('then() threw');
        $rejected->wait();
    }

    #[Test]
    public function aTimedPromiseFulfilsAfterItsDelay(): void
    {
        $loop = new LoopDriver();
        $started = hrtime(true);

        self::assertNull(Promise::delay(0.02, $loop)->wait());
        self::assertGreaterThanOrEqual(0.015, (hrtime(true) - $started) / 1e9);
    }

    #[Test]
    public function aDeferredCallableSettlesWithItsResultOrFailure(): void
    {
        $loop = new LoopDriver();
        $ran = [];
        $value = Promise::defer(static function () use (&$ran): int {
            $ran[] = 'ran';

            return 5;
        }, $loop);
        $failure = Promise::defer(static fn(): never => throw new \RuntimeException('deferred failure'), $loop);

        self::assertSame([], $ran, 'runs on the next tick');
        self::assertSame(5, $value->wait());
        $this->expectExceptionMessage('deferred failure');
        $failure->wait();
    }

    #[Test]
    public function aThenableFollowsAPromiseItResolvedWithAndIgnoresLaterCalls(): void
    {
        /** @var Promise<string> $adopted */
        $adopted = new Promise();
        $thenable = new class ($adopted) {
            /** @param Promise<string> $adopted */
            public function __construct(private readonly Promise $adopted) {}

            public function then(callable $onFulfilled, callable $onRejected): void
            {
                $onFulfilled($this->adopted); // the first call: still pending afterwards
                $onRejected(new \RuntimeException('ignored'));
                $onFulfilled('ignored too');

                throw new \RuntimeException('ignored as well');
            }
        };
        $promise = new Promise();

        $promise->resolve($thenable);
        self::assertSame(PromiseState::Pending, $promise->state);
        $adopted->resolve('from the adopted promise');

        self::assertSame('from the adopted promise', $promise->wait());
    }
}
