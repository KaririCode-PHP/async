<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Coroutine;

use KaririCode\Async\Contract\Awaitable;
use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Drives a generator as a coroutine: each value it yields is awaited — a
 * promise, an Awaitable, or a plain value taken as already fulfilled — and
 * the result is sent back into it, or the rejection thrown into it. The
 * returned promise settles with what the generator returns or throws.
 *
 * Preconditions: the callable returns a Generator, or any other value,
 * which fulfils the promise at once. With a loop each step runs in a
 * deferred callback; without one, steps run synchronously, one inside the
 * other, so a generator that yields many times needs a loop.
 *
 * Thread-safety: one loop; the generator runs in its callbacks.
 *
 * Side effects: calls the coroutine and resumes it from the event loop as
 * the yielded promises settle.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Coroutine\AsyncRunner;
 * use KaririCode\Async\Core\Promise;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 *
 * $total = AsyncRunner::run(static function () use ($loop): Generator {
 *     $price = yield Promise::resolved(1990, $loop);
 *     $shipping = yield Promise::resolved(500, $loop);
 *
 *     return $price + $shipping;
 * }, $loop)->wait();
 *
 * assert($total === 2490);
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation); PHP manual,
 * Generators.
 *
 * @see https://www.php.net/manual/en/language.generators.php
 *
 * @since 4.0.0
 *
 * @api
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
        self::step(resume: static fn(): mixed => $generator->current(), generator: $generator, deferred: $deferred, loop: $loop);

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
            /** @var mixed $yielded a promise, an awaitable or a plain value; Psalm reports a mixed assignment that no @var declares (E-077). */
            $yielded = $resume();

            if ($generator->valid()) {
                self::toPromise($yielded, $loop)->then(
                    static function (mixed $value) use ($generator, $deferred, $loop): void {
                        self::step(resume: static fn(): mixed => $generator->send($value), generator: $generator, deferred: $deferred, loop: $loop);
                    },
                    static function (\Throwable $reason) use ($generator, $deferred, $loop): void {
                        self::step(resume: static fn(): mixed => $generator->throw($reason), generator: $generator, deferred: $deferred, loop: $loop);
                    },
                );
            } else {
                $deferred->resolve($generator->getReturn());
            }
        } catch (\Throwable $e) {
            $deferred->reject($e); // the coroutine threw, or what it yielded could not be awaited
        }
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
