<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

/**
 * Something a coroutine can yield and AsyncRunner awaits, by turning it
 * into a promise: a coroutine wrapper, a timer, a channel operation.
 *
 * Preconditions: toPromise() may start the work on every call — call it
 * once and share the promise.
 *
 * Thread-safety: the promise settles through the loop the work runs on.
 *
 * Side effects: toPromise() may start the underlying work, such as a
 * coroutine running on the event loop.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Contract\Awaitable;
 * use KaririCode\Async\Contract\Promise;
 * use KaririCode\Async\Core\Coroutine\AsyncRunner;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $quote = new class ($loop) implements Awaitable {
 *     public function __construct(private $loop) {}
 *
 *     public function toPromise(): Promise
 *     {
 *         return KaririCode\Async\Core\Promise::resolved(1990, $this->loop);
 *     }
 * };
 *
 * $total = AsyncRunner::run(static function () use ($quote): Generator {
 *     return yield $quote;
 * }, $loop)->wait();
 *
 * assert($total === 1990);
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
interface Awaitable
{
    /**
     * Converts this awaitable into a Promise for uniform handling.
     *
     * @return Promise<TValue>
     */
    public function toPromise(): Promise;
}
