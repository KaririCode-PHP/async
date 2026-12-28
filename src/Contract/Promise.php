<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Contract\Async\Promise as PromisePort;

/**
 * The eventual result of an asynchronous operation, after Promises/A+:
 * pending, then fulfilled with a value or rejected with a throwable, once.
 * then(), catch() and finally() chain new promises; wait() blocks for the
 * result.
 *
 * Preconditions: a promise settles once, and later settlements are ignored;
 * handlers run when it settles — deferred to the loop when there is one,
 * synchronously otherwise. wait() returns at once when settled. Pending, it
 * waits through an event-loop suspension: in a fiber it parks the fiber; in
 * {main} it runs the loop, which inside a loop callback is refused
 * (kariricode/eventloop 2002), and a loop that runs out of work first
 * throws 2003. Without a loop, wait() on a pending promise throws
 * PromiseMisuseException (3015).
 *
 * Thread-safety: handlers run on the loop that owns the promise; settle it
 * from that loop's fibers.
 *
 * Side effects: the handler methods register callbacks that run once the
 * promise settles, deferred to the event loop; wait() runs the loop or
 * suspends the fiber until then.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $promise = KaririCode\Async\Core\Promise::resolved(21, $loop);   // any Promise chains this way
 *
 * $total = $promise
 *     ->then(static fn (int $price): int => $price * 2)
 *     ->catch(static fn (Throwable $error): int => 0)
 *     ->wait();
 *
 * assert($total === 42);
 * ```
 *
 * It extends kariricode/contract's Async\Promise, the port a package that
 * may not require this one composes through (ADR-010).
 *
 * References: ADR-001 (Independent Promise/A+ Implementation); ADR-006
 * (Waiting and Errors on kariricode/eventloop 4.2); ADR-010 (the
 * contract's promise port); Promises/A+.
 *
 * @see https://promisesaplus.com/
 *
 * @template TValue
 * @extends PromisePort<TValue>
 *
 * @since 4.0.0
 *
 * @api
 */
interface Promise extends PromisePort
{
    /**
     * Registers fulfillment and/or rejection handlers.
     *
     * Returns a new promise resolved by the return value of the invoked handler,
     * or rejected if the handler throws; a promise the handler returns is
     * adopted.
     *
     * @template TNext
     *
     * @param (callable(TValue): (TNext|PromisePort<TNext>))|null $onFulfilled
     * @param (callable(\Throwable): (TNext|PromisePort<TNext>))|null $onRejected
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
     * @throws \Throwable Rejection reason; in {main}, where wait() runs the loop, also what
     *                    another callback throws when the loop has no error handler.
     */
    public function wait(): mixed;

    /** Pending until the promise settles; never changes afterwards. */
    public PromiseState $state { get; }
}
