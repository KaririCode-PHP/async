<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

/**
 * Marker interface for values that can be yielded inside a coroutine
 * and automatically awaited by the async runner.
 *
 * Implementors: Promise, Channel receive operations, sleep timers.
 *
 * Preconditions: toPromise() may start the work on every call — call it once
 * and share the promise.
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
 * @template TValue
 *
 * @since 4.0.0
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
