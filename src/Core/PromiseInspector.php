<?php

declare(strict_types=1);

namespace KaririCode\Async\Core;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Enum\PromiseState;

/**
 * Non-blocking inspection of promise state for diagnostics and testing.
 *
 * Does not alter the promise's state or trigger any side effects.
 *
 * Example:
 *
 *     use KaririCode\Async\Core\PromiseInspector;
 *
 *     if (PromiseInspector::isPending($promise)) {
 *         error_log('still waiting');
 *     }
 *
 * @since 4.0.0
 */
final class PromiseInspector
{
    /** @param PromiseContract<mixed> $promise */
    public static function isPending(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Pending;
    }

    /** @param PromiseContract<mixed> $promise */
    public static function isFulfilled(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Fulfilled;
    }

    /** @param PromiseContract<mixed> $promise */
    public static function isRejected(PromiseContract $promise): bool
    {
        return $promise->state === PromiseState::Rejected;
    }

    /** @param PromiseContract<mixed> $promise */
    public static function isSettled(PromiseContract $promise): bool
    {
        return $promise->state->isSettled();
    }
}
