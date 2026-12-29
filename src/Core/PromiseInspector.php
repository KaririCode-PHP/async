<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Enum\PromiseState;

/**
 * Reads where a promise stands without waiting for it or changing it, for
 * diagnostics and tests.
 *
 * Preconditions: none; the answer can change as soon as the loop runs.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Deferred;
 * use KaririCode\Async\Core\PromiseInspector;
 *
 * $deferred = new Deferred();
 *
 * assert(PromiseInspector::isPending($deferred->promise));
 * $deferred->resolve('shipped');
 * assert(PromiseInspector::isFulfilled($deferred->promise));
 * assert(PromiseInspector::isSettled($deferred->promise));
 * ```
 *
 * References: ADR-001 (Independent Promise/A+ Implementation).
 *
 * @see https://promisesaplus.com/#promise-states
 *
 * @since 4.0.0
 *
 * @api
 */
final class PromiseInspector
{
    /**
     * @template TValue
     *
     * @param PromiseContract<TValue> $promise
     */
    public static function isPending(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Pending;
    }

    /**
     * @template TValue
     *
     * @param PromiseContract<TValue> $promise
     */
    public static function isFulfilled(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Fulfilled;
    }

    /**
     * @template TValue
     *
     * @param PromiseContract<TValue> $promise
     */
    public static function isRejected(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Rejected;
    }

    /**
     * @template TValue
     *
     * @param PromiseContract<TValue> $promise
     */
    public static function isSettled(PromiseContract $promise): bool
    {
        return $promise->state->isSettled();
    }
}
