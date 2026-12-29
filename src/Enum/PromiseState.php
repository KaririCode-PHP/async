<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * Where a promise stands (Promises/A+ §2.1): pending, then fulfilled or
 * rejected for good.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Deferred;
 * use KaririCode\Async\Enum\PromiseState;
 *
 * $deferred = new Deferred();
 * assert($deferred->promise->state === PromiseState::Pending);
 *
 * $deferred->reject(new RuntimeException('declined'));
 * assert($deferred->promise->state === PromiseState::Rejected);
 * assert($deferred->promise->state->isSettled());
 * ```
 *
 * References: Promises/A+ §2.1; ADR-001 (Independent Promise/A+
 * Implementation).
 *
 * @see https://promisesaplus.com/#promise-states
 *
 * @since 4.0.0
 *
 * @api
 */
enum PromiseState: string
{
    case Pending = 'pending';
    case Fulfilled = 'fulfilled';
    case Rejected = 'rejected';

    public function isSettled(): bool
    {
        return $this !== self::Pending;
    }
}
