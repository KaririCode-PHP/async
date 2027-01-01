<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\PromiseMisuseException;
use KaririCode\Async\Exception\ResolvedWithItselfException;
use KaririCode\Async\Exception\WaitWithoutLoopException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Promise::class)]
#[CoversClass(ResolvedWithItselfException::class)]
#[CoversClass(WaitWithoutLoopException::class)]
final class PromiseTest extends TestCase
{
    // ── Settlement ────────────────────────────────────────────────

    #[Test]
    public function startsInPendingState(): void
    {
        $promise = new Promise();
        $this->assertSame(PromiseState::Pending, $promise->state);
    }

    #[Test]
    public function resolveFulfillsWithValue(): void
    {
        $promise = new Promise();
        $promise->resolve(42);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(42, $promise->wait());
    }

    #[Test]
    public function rejectSetsRejectedState(): void
    {
        $exception = new \RuntimeException('fail');
        $promise = new Promise();
        $promise->reject($exception);

        $this->assertSame(PromiseState::Rejected, $promise->state);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fail');
        $promise->wait();
    }

    #[Test]
    public function doubleResolveIsIgnored(): void
    {
        $promise = new Promise();
        $promise->resolve(1);
        $promise->resolve(2); // Ignored

        $this->assertSame(1, $promise->wait());
    }

    #[Test]
    public function doubleRejectIsIgnored(): void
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

    #[Test]
    public function resolveAfterRejectIsIgnored(): void
    {
        $promise = new Promise();
        $promise->reject(new \RuntimeException('rejected'));
        $promise->resolve('too late'); // Ignored

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Resolution procedure §2.3 ────────────────────────────────

    #[Group('fail-closed')]
    #[Test]
    public function resolvingWithSelfRejects(): void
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

    #[Test]
    public function resolvingWithAnotherPromiseAdoptsItsState(): void
    {
        $inner = new Promise();
        $outer = new Promise();

        $outer->resolve($inner);

        // outer is pending until inner settles
        $this->assertSame(PromiseState::Pending, $outer->state);

        $inner->resolve('adopted');
        $this->assertSame('adopted', $outer->wait());
    }

    #[Test]
    public function resolvingWithRejectedPromiseAdoptsRejection(): void
    {
        $inner = new Promise();
        $inner->reject(new \RuntimeException('inner failure'));

        $outer = new Promise();
        $outer->resolve($inner);

        $this->assertSame(PromiseState::Rejected, $outer->state);
    }

    // ── Chaining §2.2 ────────────────────────────────────────────

    #[Test]
    public function thenReturnsNewPromise(): void
    {
        /** @var Promise<int> $promise */
        $promise = new Promise();
        $chained = $promise->then(fn(int $v) => $v * 2);

        $this->assertNotSame($promise, $chained);
    }

    #[Test]
    public function thenChainsOnFulfillment(): void
    {
        /** @var Promise<int> $promise */
        $promise = new Promise();
        $chained = $promise->then(fn(int $v) => $v * 2);

        $promise->resolve(21);

        $this->assertSame(42, $chained->wait());
    }

    #[Test]
    public function thenChainsOnRejection(): void
    {
        $promise = new Promise();
        $chained = $promise->then(null, fn(\Throwable $e) => 'recovered: ' . $e->getMessage());

        $promise->reject(new \RuntimeException('oops'));

        $this->assertSame('recovered: oops', $chained->wait());
    }

    #[Test]
    public function thenPropagatesFulfillmentWhenNoHandler(): void
    {
        /** @var Promise<string> $promise */
        $promise = new Promise();
        $chained = $promise->then(null, static fn(\Throwable $e): string => 'unused'); // no fulfilment handler

        $promise->resolve('passthrough');

        $this->assertSame('passthrough', $chained->wait());
    }

    #[Test]
    public function thenPropagatesRejectionWhenNoHandler(): void
    {
        /** @var Promise<string> $promise */
        $promise = new Promise();
        $chained = $promise->then(static fn(string $v): string => $v); // no rejection handler

        $promise->reject(new \RuntimeException('passthrough'));

        $this->assertSame(PromiseState::Rejected, $chained->state);
    }

    #[Test]
    public function multipleThenChains(): void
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

    #[Test]
    public function thenHandlerExceptionRejectsChild(): void
    {
        $promise = new Promise();
        $chained = $promise->then(fn() => throw new \LogicException('handler failed'));

        $promise->resolve('trigger');

        $this->assertSame(PromiseState::Rejected, $chained->state);
    }

    // ── catch ─────────────────────────────────────────────────────

    #[Test]
    public function catchHandlesRejection(): void
    {
        $promise = new Promise();
        $caught = $promise->catch(fn(\Throwable $e) => 'caught: ' . $e->getMessage());

        $promise->reject(new \RuntimeException('error'));

        $this->assertSame('caught: error', $caught->wait());
    }

    // ── finally ───────────────────────────────────────────────────

    #[Test]
    public function finallyCalledOnFulfillment(): void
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

    #[Test]
    public function finallyCalledOnRejection(): void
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

    #[Test]
    public function finallyExceptionOverridesOriginal(): void
    {
        $promise = new Promise();
        $final = $promise->finally(fn() => throw new \LogicException('finally error'));

        $promise->resolve('value');

        $this->assertSame(PromiseState::Rejected, $final->state);
    }

    // ── Executor ──────────────────────────────────────────────────

    #[Test]
    public function executorReceivesResolveAndReject(): void
    {
        $promise = new Promise(function (callable $resolve) {
            $resolve('from executor');
        });

        $this->assertSame('from executor', $promise->wait());
    }

    #[Test]
    public function executorExceptionRejectsPromise(): void
    {
        $promise = new Promise(function () {
            throw new \RuntimeException('executor boom');
        });

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Static factories ──────────────────────────────────────────

    #[Test]
    public function resolvedFactory(): void
    {
        $promise = Promise::resolved(99);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(99, $promise->wait());
    }

    #[Test]
    public function rejectedFactory(): void
    {
        $promise = Promise::rejected(new \RuntimeException('static'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── Already-settled handler dispatch ──────────────────────────

    #[Test]
    public function thenOnAlreadyFulfilledPromiseExecutesHandler(): void
    {
        $promise = Promise::resolved(10);
        $chained = $promise->then(fn(int $v) => $v + 5);

        $this->assertSame(15, $chained->wait());
    }

    #[Test]
    public function catchOnAlreadyRejectedPromiseExecutesHandler(): void
    {
        $promise = Promise::rejected(new \RuntimeException('already'));
        $caught = $promise->catch(fn(\Throwable $e) => 'caught');

        $this->assertSame('caught', $caught->wait());
    }

    #[Group('fail-closed')]
    #[Test]
    public function waitingForAPendingPromiseWithoutALoopFailsAtOnce(): void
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

    /** Promises/A+ §2.3.2.1: a promise that follows a pending one ignores what comes later. */
    #[Test]
    public function thePromiseThatItWasResolvedWithDecidesAlsoWhileItIsPending(): void
    {
        $source = new Promise();
        $thenable = new class {
            public ?\Closure $fulfil = null;

            public function then(callable $onFulfilled, callable $onRejected): void
            {
                $this->fulfil = $onFulfilled(...);
            }
        };
        $following = [new Promise(), new Promise()];
        $following[0]->resolve($source);
        $following[1]->resolve($thenable);

        foreach ($following as $promise) {
            $promise->resolve('later');
            $promise->reject(new \RuntimeException('later'));
            $promise->resolve(Promise::resolved('later'));
            self::assertSame(PromiseState::Pending, $promise->state);
        }

        $source->resolve('from the source');
        $thenable->fulfil?->__invoke('from the thenable');

        self::assertSame(['from the source', 'from the thenable'], [$following[0]->wait(), $following[1]->wait()]);
    }

    /** It can be called by nobody outside, so it makes no promise. */
    #[Test]
    public function anObjectWhoseThenIsPrivateIsAPlainValue(): void
    {
        $object = new class {
            public string $called = 'no';

            public function touch(): void
            {
                $this->then();
            }

            private function then(): void
            {
                $this->called = 'yes';
            }
        };

        self::assertSame($object, Promise::resolved($object)->wait());
        self::assertSame('no', $object->called);
    }
}
