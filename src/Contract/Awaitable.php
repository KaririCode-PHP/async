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
 *     $awaitable->toPromise()->then(static fn (mixed $result) => print "done\n");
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
