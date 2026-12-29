<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\ValueObject\TaskDescriptor;

/**
 * Schedules work on the loop: once on the next tick by priority, once
 * after a delay, or every interval, with a descriptor to cancel the timed
 * ones.
 *
 * Preconditions: delays and intervals are in seconds; tasks run from the
 * loop, so nothing happens until it runs; cancel() takes the descriptor the
 * scheduling call returned.
 *
 * Thread-safety: one scheduler per loop.
 *
 * Side effects: scheduling registers callbacks or timers on the event loop;
 * tasks run later, from the loop.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Scheduler\TaskScheduler;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $scheduler = new TaskScheduler($loop);   // the Scheduler of this package
 * $beats = 0;
 *
 * $heartbeat = $scheduler->every(static function () use (&$beats): void {
 *     ++$beats;
 * }, 0.001);
 * $scheduler->delay(static fn () => $scheduler->cancel($heartbeat), 0.01);
 * $loop->run();
 *
 * assert($beats > 0 && $scheduler->pendingCount === 0);
 * ```
 *
 * References: ADR-006 (Waiting and Errors on kariricode/eventloop 4.2).
 *
 * @see https://github.com/KaririCode-PHP/eventloop
 *
 * @since 4.0.0
 *
 * @api
 */
interface Scheduler
{
    /**
     * Schedules a one-shot task for deferred execution.
     *
     * @template TResult
     *
     * @param callable(): TResult $task
     *
     * @return Promise<TResult>
     */
    public function schedule(
        callable $task,
        TaskPriority $priority = TaskPriority::Normal,
    ): Promise;

    /**
     * Schedules a task to execute after a delay.
     *
     * @param callable(): void $task
     * @param float            $delaySeconds
     */
    public function delay(callable $task, float $delaySeconds): TaskDescriptor;

    /**
     * Schedules a recurring task at a fixed interval.
     *
     * @param callable(): void $task
     * @param float            $intervalSeconds
     */
    public function every(callable $task, float $intervalSeconds): TaskDescriptor;

    /**
     * Cancels a previously scheduled task.
     */
    public function cancel(TaskDescriptor $descriptor): void;

    /** Tasks scheduled and not yet run. */
    public int $pendingCount { get; }
}
