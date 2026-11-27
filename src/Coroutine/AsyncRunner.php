<?php

declare(strict_types=1);

namespace KaririCode\Async\Coroutine;

use KaririCode\Async\Contract\Awaitable;
use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Coroutine runner that enables async/await-style programming with generators.
 *
 * A generator that yields Promises or Awaitables is automatically driven:
 * each yielded value is awaited, and the resolved value is sent back
 * to the generator. If a yielded promise rejects, the exception is
 * thrown into the generator.
 *
 * Usage:
 *   $result = AsyncRunner::run(function () {
 *       $user = yield $fetchUser(42);
 *       $posts = yield $fetchPosts($user->id);
 *       return $posts;
 *   }, $loop);
 *
 *   // $result is a Promise<mixed>
 *
 * @since 4.0.0
 */
final class AsyncRunner
{
    /**
     * Runs a generator-based coroutine, returning a promise for its result.
     *
     * @param callable(): mixed $coroutine a generator function; plain return values resolve immediately
     *
     * @return PromiseContract<mixed>
     */
    public static function run(callable $coroutine, ?EventLoop $loop = null): PromiseContract
    {
        try {
            $generator = $coroutine();
        } catch (\Throwable $e) {
            return Promise::rejected($e, $loop);
        }

        if (!$generator instanceof \Generator) {
            return Promise::resolved($generator, $loop);
        }

        $deferred = new Deferred($loop);
        // current() runs the body up to the FIRST yield; send() would skip it
        self::step(static fn(): mixed => $generator->current(), $generator, $deferred, $loop);

        return $deferred->promise;
    }

    /**
     * Run one generator step and chain the next one on the yielded promise.
     *
     * @param \Closure(): mixed $resume current() to start, send() or throw() to continue
     * @param Deferred<mixed> $deferred
     */
    private static function step(\Closure $resume, \Generator $generator, Deferred $deferred, ?EventLoop $loop): void
    {
        try {
            $yielded = $resume();
        } catch (\Throwable $e) {
            $deferred->reject($e);

            return;
        }

        if (!$generator->valid()) {
            $deferred->resolve($generator->getReturn());

            return;
        }

        self::toPromise($yielded, $loop)->then(
            static function (mixed $value) use ($generator, $deferred, $loop): void {
                self::step(static fn(): mixed => $generator->send($value), $generator, $deferred, $loop);
            },
            static function (\Throwable $reason) use ($generator, $deferred, $loop): void {
                self::step(static fn(): mixed => $generator->throw($reason), $generator, $deferred, $loop);
            },
        );
    }

    /**
     * Converts an arbitrary yielded value to a Promise.
     *
     * @return PromiseContract<mixed>
     */
    private static function toPromise(mixed $value, ?EventLoop $loop): PromiseContract
    {
        if ($value instanceof PromiseContract) {
            return $value;
        }

        if ($value instanceof Awaitable) {
            return $value->toPromise();
        }

        // Plain value — resolve immediately
        return Promise::resolved($value, $loop);
    }

    /**
     * Runs several coroutines concurrently; the promise fulfils with their
     * results, keyed like the input, or rejects with the first failure.
     *
     * @param array<int|string, callable(): \Generator> $coroutines
     *
     * @return PromiseContract<array<int|string, mixed>>
     */
    public static function parallel(array $coroutines, EventLoop $loop): PromiseContract
    {
        return (new PromiseAggregator($loop))->all(array_map(
            static fn(callable $coroutine): PromiseContract => self::run($coroutine, $loop),
            $coroutines,
        ));
    }
}
