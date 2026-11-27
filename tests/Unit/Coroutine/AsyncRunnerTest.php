<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Coroutine;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Coroutine\AsyncRunner;
use KaririCode\Async\Enum\PromiseState;
use PHPUnit\Framework\TestCase;

final class AsyncRunnerTest extends TestCase
{
    public function testRunWithNonGeneratorReturnsResolvedPromise(): void
    {
        $promise = AsyncRunner::run(fn() => 42);
        $this->assertSame(42, $promise->wait());
    }

    public function testRunWithGeneratorResolvesYieldedValues(): void
    {
        $promise = AsyncRunner::run(function () {
            $a = yield Promise::resolved(10);
            $b = yield Promise::resolved(20);

            return $a + $b;
        });

        $this->assertSame(30, $promise->wait());
    }

    public function testRunWithGeneratorPropagatesYieldedRejection(): void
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

    public function testRunRejectsOnUncaughtGeneratorException(): void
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

    public function testRunWithPlainYieldedValues(): void
    {
        $promise = AsyncRunner::run(function () {
            $a = yield 5;
            $b = yield 10;

            return $a + $b;
        });

        $this->assertSame(15, $promise->wait());
    }

    public function testRunRejectsIfCoroutineFactoryThrows(): void
    {
        $promise = AsyncRunner::run(function () {
            throw new \RuntimeException('factory error');
        });

        // The generator throws immediately on first ->send(null)
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testRunWithEmptyGenerator(): void
    {
        $promise = AsyncRunner::run(function () {
            if (false) {
                yield;
            }

            return 'done';
        });

        $this->assertSame('done', $promise->wait());
    }

    public function testRunWithNestedPromiseChain(): void
    {
        $promise = AsyncRunner::run(function () {
            $inner = Promise::resolved(3)->then(fn(int $v) => $v * 7);
            $result = yield $inner;

            return $result;
        });

        $this->assertSame(21, $promise->wait());
    }
}
