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
 * ```php
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\Async\Enum\TaskPriority;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1);
 * $order = new ArrayObject();
 * $task = static fn (string $name): Closure => static fn () => $order->append($name);
 *
 * $pool->submit($task('running'));                          // takes the only slot
 * $pool->submit($task('metrics'), TaskPriority::Low);       // both wait in the backlog
 * $pool->submit($task('charge'), TaskPriority::Critical);
 * $loop->run();
 *
 * assert($order->getArrayCopy() === ['running', 'charge', 'metrics']);
 * ```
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
