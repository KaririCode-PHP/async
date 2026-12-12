<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

use KaririCode\Async\Enum\WorkerStatus;

/**
 * Runs tasks concurrently and hands back a promise of each result. The
 * workers of this package run each task in a fiber of the loop.
 *
 * Preconditions: submit() returns a promise of the task's result; after
 * stop(), it throws WorkerMisuseException (3032).
 *
 * Thread-safety: a worker runs its tasks as fibers of one loop.
 *
 * Side effects: submit() runs the task in a fiber started from the event
 * loop; stop() makes the worker refuse further tasks.
 *
 * Example:
 *
 *     $worker->submit(static fn (): int => expensive())->then(static fn (int $result) => print $result . "\n");
 *     $worker->stop(); // refuses further tasks
 *
 * References: ADR-004 (Fiber-Based Worker Pool).
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 *
 * @since 4.0.0
 *
 * @api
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
