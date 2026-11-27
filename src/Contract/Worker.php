<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Enum\WorkerStatus;

/**
 * Worker contract for parallel task execution.
 *
 * A worker encapsulates a unit of concurrent execution — either a Fiber,
 * a child process (ext-parallel), or a coroutine slot in the event loop.
 *
 * Preconditions: submit() returns a promise of the task's result; after
 * stop(), it throws WorkerMisuseException (3032).
 *
 * Thread-safety: a worker runs its tasks as fibers of one loop.
 *
 * Side effects: submit() runs the task in a fiber started from the event
 * loop; stop() makes the worker refuse further tasks.
 *
 * References: ADR-004 (Fiber-Based Worker Pool with Least-Loaded Dispatch).
 *
 * Example:
 *
 *     $worker->submit(static fn (): int => expensive())->then(static fn (int $result) => print "{$result}\n");
 *     $worker->stop(); // refuses further tasks
 *
 * @since 4.0.0
 */
interface Worker
{
    /**
     * Submits a callable for execution by this worker.
     *
     * @template TResult
     *
     * @param callable(): TResult $task
     *
     * @return Promise<TResult>
     */
    public function submit(callable $task): Promise;

    public function stop(): void;

    public string $id { get; }

    public WorkerStatus $status { get; }
}
