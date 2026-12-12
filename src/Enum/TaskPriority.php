<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * The priority of a task in TaskScheduler::schedule() and in a WorkerPool
 * backlog: Critical runs first, Idle last, and tasks of one priority run
 * in the order they were submitted.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     use KaririCode\Async\Enum\TaskPriority;
 *
 *     $scheduler->schedule(static fn () => flushMetrics(), TaskPriority::Low);
 *     $pool->submit(static fn () => chargeCard($order), TaskPriority::Critical);
 *
 * References: ADR-004 (Fiber-Based Worker Pool).
 *
 * @see https://www.php.net/manual/en/class.splpriorityqueue.php
 *
 * @since 4.0.0
 *
 * @api
 */
enum TaskPriority: int
{
    case Critical = 0;
    case High = 1;
    case Normal = 2;
    case Low = 3;
    case Idle = 4;
}
