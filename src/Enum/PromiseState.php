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
 *     use KaririCode\Async\Enum\PromiseState;
 *
 *     $promise->state === PromiseState::Pending;   // until it settles
 *     $promise->state->isSettled();                // true once fulfilled or rejected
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
