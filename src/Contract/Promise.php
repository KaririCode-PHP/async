<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Enum\PromiseState;

/**
 * Promise/A+ compliant contract.
 *
 * Represents the eventual completion or failure of an asynchronous operation.
 * Independent of the EventLoop's Future — this contract supports full chaining,
 * aggregation, and coroutine composition on top of the event loop primitives.
 *
 * Spec compliance:
 *   - 2.1: A promise is in one of three states: Pending, Fulfilled, Rejected.
 *   - 2.2: then() returns a new promise (chaining).
 *   - 2.3: Resolution procedure handles thenables and promise adoption.
 *
 * Preconditions: a promise settles once, and later settlements are ignored;
 * handlers run when it settles — deferred to the loop when there is one,
 * synchronously otherwise. wait() returns at once when settled and, with a
 * loop, suspends the fiber or runs the loop until then; without a loop,
 * wait() on a pending promise throws PromiseException (3015) at once.
 *
 * Thread-safety: handlers run on the loop that owns the promise; settle it
 * from that loop's fibers.
 *
 * Side effects: the handler methods register callbacks that run once the
 * promise settles, deferred to the event loop; wait() runs the loop or
 * suspends the fiber until then.
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * Example:
 *
 *     $promise
 *         ->then(static fn (int $total): int => $total * 2)
 *         ->catch(static fn (\Throwable $error): int => 0)
 *         ->finally(static fn () => print "settled\n");
 *
 * @template TValue
 *
 * @since 4.0.0
 */
interface Promise
{
    /**
     * Registers fulfillment and/or rejection handlers.
     *
     * Returns a new promise resolved by the return value of the invoked handler,
     * or rejected if the handler throws.
     *
     * @template TNext
     *
     * @param (callable(TValue): TNext)|null  $onFulfilled
     * @param (callable(\Throwable): TNext)|null $onRejected
     *
     * @return self<TNext>
     */
    public function then(?callable $onFulfilled = null, ?callable $onRejected = null): self;

    /**
     * Registers a rejection handler. Shorthand for then(null, $onRejected).
     *
     * @template TNext
     *
     * @param callable(\Throwable): TNext $onRejected
     *
     * @return self<TNext>
     */
    public function catch(callable $onRejected): self;

    /**
     * Registers a handler invoked when the promise settles (regardless of outcome).
     *
     * The handler receives no arguments. The returned promise adopts the
     * original settlement unless the finally handler throws.
     *
     * @param callable(): void $onFinally
     *
     * @return self<TValue>
     */
    public function finally(callable $onFinally): self;

    /**
     * Blocks until the promise settles and returns the fulfillment value.
     *
     * If rejected, throws the rejection reason.
     * Drives the event loop while waiting.
     *
     * @return TValue
     *
     * @throws \Throwable Rejection reason.
     */
    public function wait(): mixed;

    /** Pending until the promise settles; never changes afterwards. */
    public PromiseState $state { get; }
}
