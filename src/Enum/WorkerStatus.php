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
 * ```php
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\Async\Enum\WorkerStatus;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $worker = new FiberWorker('mailer', LoopFactory::create());
 * assert($worker->status === WorkerStatus::Idle);
 *
 * $worker->stop();
 * assert($worker->status === WorkerStatus::Stopped);
 * assert(!$worker->status->isActive());
 * ```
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
