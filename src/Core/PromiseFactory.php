<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Contract\Async\PromiseFactory as PromiseFactoryPort;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Makes settled promises on one event loop, for kariricode/contract's
 * Async\PromiseFactory: the first link of a chain a package composes
 * through the contract's port, such as the pipeline of ARFA 1.3's
 * Algorithm 2 (ADR-010).
 *
 * Preconditions: resolved() adopts a promise or a thenable it is given
 * (Promises/A+ §2.3); rejected() never fulfils. The handlers of what it
 * makes run on its loop, so the application runs that loop.
 *
 * Thread-safety: one per loop; the promises it makes belong to that loop.
 *
 * Side effects: none of its own; Promise::resolved() and rejected() settle
 * a new promise, and its handlers are deferred to the loop.
 *
 * Example:
 *
 *     $promises = new PromiseFactory($loop);
 *     $promises->resolved($state)->then($stage)->then(null, $recover);
 *
 * References: ADR-001 (Independent Promise/A+ Implementation); ADR-010
 * (the contract's promise port); Promises/A+.
 *
 * @see https://promisesaplus.com/
 * @since 4.3.0
 * @api
 */
final readonly class PromiseFactory implements PromiseFactoryPort
{
    public function __construct(
        private EventLoop $loop,
    ) {}

    /**
     * @template T
     *
     * @param T $value
     *
     * @return PromiseContract<T>
     */
    #[\Override]
    public function resolved(mixed $value): PromiseContract
    {
        return Promise::resolved($value, $this->loop);
    }

    /**
     * @return PromiseContract<never>
     */
    #[\Override]
    public function rejected(\Throwable $reason): PromiseContract
    {
        return Promise::rejected($reason, $this->loop);
    }
}
