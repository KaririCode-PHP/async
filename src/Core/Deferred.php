<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Splits a promise in two: whoever does the work holds the Deferred and
 * settles it, everyone else gets $promise and only waits for it.
 *
 * Preconditions: settle it once: later resolve() or reject() calls are
 * ignored. resolve() with a promise that is still pending does not settle it
 * yet, so until that promise settles a later call still counts (Promises/A+
 * §2.3.2.1 would ignore it). With a loop, handlers run on its next tick;
 * without one, inside resolve() or reject().
 *
 * Thread-safety: settle it from the fibers of the loop it was given.
 *
 * Side effects: resolve() and reject() settle the promise, which defers its
 * handlers to the loop.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Deferred;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $deferred = new Deferred($loop);
 * $loop->delay(0.001, static fn () => $deferred->resolve('pong'));
 *
 * assert($deferred->promise->wait() === 'pong');
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * @see https://promisesaplus.com/
 *
 * @template TValue
 *
 * @since 4.0.0
 *
 * @api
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
     * @param mixed $value a TValue, a promise of one, or a thenable (Promises/A+ §2.3)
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
