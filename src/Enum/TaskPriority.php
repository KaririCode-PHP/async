<?php

declare(strict_types=1);

namespace KaririCode\Async\Enum;

/**
 * Task execution priority for the scheduler.
 *
 * Higher priority tasks are dequeued before lower priority tasks.
 * Within the same priority, FIFO ordering is preserved.
 *
 * References: ADR-004 (Fiber-Based Worker Pool with Least-Loaded Dispatch).
 *
 * @since 4.0.0
 */
enum TaskPriority: int
{
    case Critical = 0;
    case High = 1;
    case Normal = 2;
    case Low = 3;
    case Idle = 4;
}
