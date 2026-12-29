<?php

declare(strict_types=1);

namespace KaririCode\Async\ValueObject;

use KaririCode\Async\Enum\TaskPriority;

/**
 * The handle a scheduler returns for a delayed, recurring or cron task:
 * its id, its priority, when it was scheduled and, for a recurring task,
 * its interval. Pass it back to cancel or unregister the task.
 *
 * Preconditions: built by TaskScheduler and CronScheduler; scheduledAt is
 * Unix seconds read from the scheduler's clock.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Scheduler\TaskScheduler;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $scheduler = new TaskScheduler(LoopFactory::create());
 * $sync = $scheduler->every(static fn () => null, 30.0);
 *
 * assert($sync->isRecurring() && $sync->intervalSeconds === 30.0);
 * $scheduler->cancel($sync);
 * assert($scheduler->pendingCount === 0);
 * ```
 *
 * References: ADR-007 (Cron Expressions).
 *
 * @see https://github.com/KaririCode-PHP/async
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class TaskDescriptor
{
    public function __construct(
        public string $id,
        public TaskPriority $priority,
        public float $scheduledAt,
        public ?float $intervalSeconds = null,
    ) {}

    public function isRecurring(): bool
    {
        return $this->intervalSeconds !== null;
    }
}
