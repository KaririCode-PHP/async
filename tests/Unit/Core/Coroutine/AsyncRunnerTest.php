<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Coroutine;

use KaririCode\Async\Contract\Awaitable;
use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Coroutine\AsyncRunner;
use KaririCode\Async\Core\Coroutine\GeneratorCoroutine;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AsyncRunner::class)]
#[CoversClass(GeneratorCoroutine::class)]
final class AsyncRunnerTest extends TestCase
{
    #[Test]
    public function runWithNonGeneratorReturnsResolvedPromise(): void
    {
        $promise = AsyncRunner::run(fn() => 42);
        $this->assertSame(42, $promise->wait());
    }

    #[Test]
    public function runWithGeneratorResolvesYieldedValues(): void
    {
        $promise = AsyncRunner::run(function () {
            $a = yield Promise::resolved(10);
            $b = yield Promise::resolved(20);
            self::assertIsInt($a);
            self::assertIsInt($b);

            return $a + $b;
        });

        $this->assertSame(30, $promise->wait());
    }

    #[Test]
    public function runWithGeneratorPropagatesYieldedRejection(): void
    {
        $promise = AsyncRunner::run(function () {
            try {
                yield Promise::rejected(new \RuntimeException('inner fail'));

                return 'unreachable';
            } catch (\RuntimeException $e) {
                return 'caught: ' . $e->getMessage();
            }
        });

        $this->assertSame('caught: inner fail', $promise->wait());
    }

    #[Test]
    public function runRejectsOnUncaughtGeneratorException(): void
    {
        $promise = AsyncRunner::run(function () {
            yield Promise::resolved(1);

            throw new \LogicException('boom');
        });

        $this->assertSame(PromiseState::Rejected, $promise->state);

        try {
            $promise->wait();
            $this->fail('Expected LogicException');
        } catch (\LogicException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
    }

    #[Test]
    public function runWithPlainYieldedValues(): void
    {
        $promise = AsyncRunner::run(function () {
            $a = yield 5;
            $b = yield 10;
            self::assertIsInt($a);
            self::assertIsInt($b);

            return $a + $b;
        });

        $this->assertSame(15, $promise->wait());
    }

    #[Test]
    public function runRejectsIfCoroutineFactoryThrows(): void
    {
        $promise = AsyncRunner::run(function () {
            throw new \RuntimeException('factory error');
        });

        // The generator throws immediately on first ->send(null)
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    #[Test]
    public function runWithEmptyGenerator(): void
    {
        $promise = AsyncRunner::run(static function (): \Generator {
            yield from []; // a generator that yields nothing

            return 'done';
        });

        $this->assertSame('done', $promise->wait());
    }

    #[Test]
    public function runWithNestedPromiseChain(): void
    {
        $promise = AsyncRunner::run(function () {
            $inner = Promise::resolved(3)->then(fn(int $v) => $v * 7);
            $result = yield $inner;

            return $result;
        });

        $this->assertSame(21, $promise->wait());
    }

    #[Test]
    public function aYieldedAwaitableIsAwaited(): void
    {
        $loop = new LoopDriver();
        $inner = new GeneratorCoroutine(static function (): \Generator {
            $value = yield Promise::resolved(20);
            self::assertIsInt($value);

            return $value + 1;
        }, $loop);

        $promise = AsyncRunner::run(static function () use ($inner): \Generator {
            $value = yield $inner;
            self::assertIsInt($value);

            return $value * 2;
        }, $loop);

        self::assertSame(42, $promise->wait());
    }

    #[Test]
    public function parallelCoroutinesKeepTheirKeysAndTheFirstFailureRejects(): void
    {
        $loop = new LoopDriver();
        $later = static fn(float $seconds, string $value): \Closure => static function () use ($loop, $seconds, $value): \Generator {
            yield Promise::delay($seconds, $loop);

            return $value;
        };

        $results = AsyncRunner::parallel(['slow' => $later(0.02, 's'), 'fast' => $later(0.01, 'f')], $loop);
        $failure = AsyncRunner::parallel([static function (): \Generator {
            yield Promise::resolved(null);

            throw new \RuntimeException('coroutine failed');
        }], $loop);

        self::assertSame(['slow' => 's', 'fast' => 'f'], $results->wait());
        $this->expectExceptionMessage('coroutine failed');
        $failure->wait();
    }

    #[Test]
    public function eachToPromiseStartsTheCoroutineAgain(): void
    {
        $runs = 0;
        $coroutine = new GeneratorCoroutine(static function () use (&$runs): \Generator {
            ++$runs;
            yield from [];

            return $runs;
        });

        self::assertSame(1, $coroutine->toPromise()->wait());
        self::assertSame(2, $coroutine->toPromise()->wait());
    }

    #[Test]
    public function anAwaitableThatCannotProduceItsPromiseRejectsTheCoroutine(): void
    {
        $loop = new LoopDriver();
        $broken = new class implements Awaitable {
            public function toPromise(): PromiseContract
            {
                throw new \LogicException('no promise');
            }
        };
        $coroutine = static function () use ($broken): \Generator {
            yield Promise::resolved(1);

            return yield $broken; // not the first step: it runs from a promise handler
        };

        $first = AsyncRunner::run(static function () use ($broken): \Generator {
            return yield $broken;
        }, $loop);
        $later = AsyncRunner::run($coroutine, $loop);

        foreach ([$first, $later] as $promise) {
            try {
                $promise->wait();
                self::fail('rejected');
            } catch (\LogicException $e) {
                self::assertSame('no promise', $e->getMessage());
            }
        }
    }
}
