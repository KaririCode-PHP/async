<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * Promise/A+ state enumeration.
 *
 * Once a promise transitions from Pending, the transition is irreversible.
 * Fulfilled and Rejected are terminal states.
 *
 * @since 4.0.0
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
