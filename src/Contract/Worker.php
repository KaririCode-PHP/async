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
 * ```php
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\Async\Enum\WorkerStatus;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $worker = new FiberWorker('invoices', $loop);   // a Worker backed by fibers
 *
 * $total = $worker->submit(static fn (): int => 1990 + 500)->wait();
 * $worker->stop();   // refuses further tasks
 *
 * assert($total === 2490);
 * assert($worker->status === WorkerStatus::Stopped);
 * ```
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
