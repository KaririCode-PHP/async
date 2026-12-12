<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * Where a worker stands: idle with no task in flight, running one or more,
 * or stopped for good.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     use KaririCode\Async\Enum\WorkerStatus;
 *
 *     $worker->status === WorkerStatus::Idle;   // no task in flight
 *     $worker->status->isActive();              // false once stopped
 *
 * References: ADR-004 (Fiber-Based Worker Pool).
 *
 * @see https://github.com/KaririCode-PHP/async
 *
 * @since 4.0.0
 *
 * @api
 */
enum WorkerStatus: string
{
    case Idle = 'idle';
    case Running = 'running';
    case Stopped = 'stopped';

    public function isActive(): bool
    {
        return $this === self::Idle || $this === self::Running;
    }
}
