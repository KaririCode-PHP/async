<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\PromiseMisuseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Promise::class)]
#[CoversClass(PromiseMisuseException::class)]
final class PromiseTest extends TestCase
{
    // ── Settlement ────────────────────────────────────────────────

    public function testStartsInPendingState(): void
    {
        $promise = new Promise();
        $this->assertSame(PromiseState::Pending, $promise->state);
    }

    public function testResolveFulfillsWithValue(): void
    {
        $promise = new Promise();
        $promise->resolve(42);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(42, $promise->wait());
    }

    public function testRejectSetsRejectedState(): void
    {
        $exception = new \RuntimeException('fail');
        $promise = new Promise();
        $promise->reject($exception);

        $this->assertSame(PromiseState::Rejected, $promise->state);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fail');
        $promise->wait();
    }

    public function testDoubleResolveIsIgnored(): void
    {
        $promise = new Promise();
        $promise->resolve(1);
        $promise->resolve(2); // Ignored

        $this->assertSame(1, $promise->wait());
    }

    public function testDoubleRejectIsIgnored(): void
    {
        $promise = new Promise();
        $promise->reject(new \RuntimeException('first'));
        $promise->reject(new \RuntimeException('second')); // Ignored

        try {
            $promise->wait();
        } catch (\RuntimeException $e) {
            $this->assertSame('first', $e->getMessage());
        }
    }

    public function testResolveAfterRejectIsIgnored(): void
    {
        $promise = new Promise();
        $promise->reject(new \RuntimeException('rejected'));
        $promise->resolve('too late'); // Ignored

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Resolution procedure §2.3 ────────────────────────────────

    public function testResolvingWithSelfRejects(): void
    {
        $promise = new Promise();
        $promise->resolve($promise);

        $this->assertSame(PromiseState::Rejected, $promise->state);

        try {
            $promise->wait();
            $this->fail('Expected PromiseMisuseException');
        } catch (PromiseMisuseException $e) {
            $this->assertSame(3012, $e->getCode());
        }
    }

    public function testResolvingWithAnotherPromiseAdoptsItsState(): void
    {
        $inner = new Promise();
        $outer = new Promise();

        $outer->resolve($inner);

        // outer is pending until inner settles
        $this->assertSame(PromiseState::Pending, $outer->state);

        $inner->resolve('adopted');
        $this->assertSame('adopted', $outer->wait());
    }

    public function testResolvingWithRejectedPromiseAdoptsRejection(): void
    {
        $inner = new Promise();
        $inner->reject(new \RuntimeException('inner failure'));

        $outer = new Promise();
        $outer->resolve($inner);

        $this->assertSame(PromiseState::Rejected, $outer->state);
    }

    // ── Chaining §2.2 ────────────────────────────────────────────

    public function testThenReturnsNewPromise(): void
    {
        /** @var Promise<int> $promise */
        $promise = new Promise();
        $chained = $promise->then(fn(int $v) => $v * 2);

        $this->assertNotSame($promise, $chained);
    }

    public function testThenChainsOnFulfillment(): void
    {
        /** @var Promise<int> $promise */
        $promise = new Promise();
        $chained = $promise->then(fn(int $v) => $v * 2);

        $promise->resolve(21);

        $this->assertSame(42, $chained->wait());
    }

    public function testThenChainsOnRejection(): void
    {
        $promise = new Promise();
        $chained = $promise->then(null, fn(\Throwable $e) => 'recovered: ' . $e->getMessage());

        $promise->reject(new \RuntimeException('oops'));

        $this->assertSame('recovered: oops', $chained->wait());
    }

    public function testThenPropagatesFulfillmentWhenNoHandler(): void
    {
        /** @var Promise<string> $promise */
        $promise = new Promise();
        $chained = $promise->then(null, static fn(\Throwable $e): string => 'unused'); // no fulfilment handler

        $promise->resolve('passthrough');

        $this->assertSame('passthrough', $chained->wait());
    }

    public function testThenPropagatesRejectionWhenNoHandler(): void
    {
        /** @var Promise<string> $promise */
        $promise = new Promise();
        $chained = $promise->then(static fn(string $v): string => $v); // no rejection handler

        $promise->reject(new \RuntimeException('passthrough'));

        $this->assertSame(PromiseState::Rejected, $chained->state);
    }

    public function testMultipleThenChains(): void
    {
        /** @var Promise<int> $promise */
        $promise = new Promise();
        $result = $promise
            ->then(fn(int $v) => $v + 1)
            ->then(fn(int $v) => $v * 10)
            ->then(fn(int $v) => "result: {$v}");

        $promise->resolve(4);

        $this->assertSame('result: 50', $result->wait());
    }

    public function testThenHandlerExceptionRejectsChild(): void
    {
        $promise = new Promise();
        $chained = $promise->then(fn() => throw new \LogicException('handler failed'));

        $promise->resolve('trigger');

        $this->assertSame(PromiseState::Rejected, $chained->state);
    }

    // ── catch ─────────────────────────────────────────────────────

    public function testCatchHandlesRejection(): void
    {
        $promise = new Promise();
        $caught = $promise->catch(fn(\Throwable $e) => 'caught: ' . $e->getMessage());

        $promise->reject(new \RuntimeException('error'));

        $this->assertSame('caught: error', $caught->wait());
    }

    // ── finally ───────────────────────────────────────────────────

    public function testFinallyCalledOnFulfillment(): void
    {
        $finallyCalled = false;
        $promise = new Promise();
        $final = $promise->finally(function () use (&$finallyCalled) {
            $finallyCalled = true;
        });

        $promise->resolve('value');

        $this->assertSame('value', $final->wait());
        $this->assertTrue($finallyCalled);
    }

    public function testFinallyCalledOnRejection(): void
    {
        $finallyCalled = false;
        $promise = new Promise();
        $final = $promise->finally(function () use (&$finallyCalled) {
            $finallyCalled = true;
        });

        $promise->reject(new \RuntimeException('err'));

        try {
            $final->wait();
        } catch (\RuntimeException) {
        }

        $this->assertTrue($finallyCalled);
    }

    public function testFinallyExceptionOverridesOriginal(): void
    {
        $promise = new Promise();
        $final = $promise->finally(fn() => throw new \LogicException('finally error'));

        $promise->resolve('value');

        $this->assertSame(PromiseState::Rejected, $final->state);
    }

    // ── Executor ──────────────────────────────────────────────────

    public function testExecutorReceivesResolveAndReject(): void
    {
        $promise = new Promise(function (callable $resolve) {
            $resolve('from executor');
        });

        $this->assertSame('from executor', $promise->wait());
    }

    public function testExecutorExceptionRejectsPromise(): void
    {
        $promise = new Promise(function () {
            throw new \RuntimeException('executor boom');
        });

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Static factories ──────────────────────────────────────────

    public function testResolvedFactory(): void
    {
        $promise = Promise::resolved(99);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(99, $promise->wait());
    }

    public function testRejectedFactory(): void
    {
        $promise = Promise::rejected(new \RuntimeException('static'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Already-settled handler dispatch ──────────────────────────

    public function testThenOnAlreadyFulfilledPromiseExecutesHandler(): void
    {
        $promise = Promise::resolved(10);
        $chained = $promise->then(fn(int $v) => $v + 5);

        $this->assertSame(15, $chained->wait());
    }

    public function testCatchOnAlreadyRejectedPromiseExecutesHandler(): void
    {
        $promise = Promise::rejected(new \RuntimeException('already'));
        $caught = $promise->catch(fn(\Throwable $e) => 'caught');

        $this->assertSame('caught', $caught->wait());
    }

    public function testWaitingForAPendingPromiseWithoutALoopFailsAtOnce(): void
    {
        $promise = new Promise();
        $started = hrtime(true);

        try {
            $promise->wait();
            self::fail('Expected PromiseMisuseException.');
        } catch (PromiseMisuseException $exception) {
            self::assertSame(3015, $exception->getCode());
            self::assertLessThan(100_000_000, hrtime(true) - $started, 'no spinning before the failure');
        }
    }
}
