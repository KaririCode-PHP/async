<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Deferred separates the settlement API from the consumer API.
 *
 * The creator holds the Deferred (resolve/reject), while consumers
 * only receive the Promise (then/catch/finally/wait).
 *
 * This is the standard "Future" pattern adapted for Promise/A+.
 *
 * Preconditions: settle it once: later resolve() or reject() calls are
 * ignored. With a loop, handlers run on its next tick; without one, inside
 * resolve() or reject().
 *
 * Thread-safety: settle it from the fibers of the loop it was given.
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * Example:
 *
 *     use KaririCode\Async\Core\Deferred;
 *
 *     $deferred = new Deferred($loop);
 *     $loop->delay(0.1, static fn () => $deferred->resolve('pong'));
 *     $deferred->promise->then(static fn (string $value) => print "{$value}\n"); // handlers run on the loop
 *     $loop->run();
 *
 * @template TValue
 *
 * @since 4.0.0
 */
final class Deferred
{
    /** @var Promise<TValue> */
    public private(set) Promise $promise;

    public function __construct(?EventLoop $loop = null)
    {
        $this->promise = new Promise(loop: $loop);
    }

    /**
     * Fulfills the promise with the given value (or adopts another promise).
     *
     * @param TValue|PromiseContract<TValue> $value
     */
    public function resolve(mixed $value): void
    {
        $this->promise->resolve($value);
    }

    /**
     * Rejects the promise with the given reason.
     */
    public function reject(\Throwable $reason): void
    {
        $this->promise->reject($reason);
    }
}
