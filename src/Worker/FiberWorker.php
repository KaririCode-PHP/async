<?php

declare(strict_types=1);

namespace KaririCode\Async\Worker;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Contract\Worker as WorkerContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\WorkerStatus;
use KaririCode\Async\Exception\WorkerException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Runs each submitted task inside its own Fiber.
 *
 * The fiber is started from a loop callback. When the task blocks — on a
 * channel send/receive or an EventLoop Suspension — its fiber suspends and
 * the loop goes on running other tasks; whoever wakes it (a channel, a
 * timer) resumes it from a later loop callback. The promise returned by
 * submit() settles with the task's result or error.
 *
 * `maxConcurrentFibers` caps tasks in flight, counted from submit() until
 * the task finishes, so a burst of submissions in one tick is capped too.
 * A task that waits forever keeps its slot.
 *
 * stop() rejects new submissions; tasks already in flight finish.
 *
 * Preconditions: at most maxConcurrentFibers tasks are in flight: submit()
 * beyond that throws WorkerFailureException (poolExhausted, 3030) instead of
 * queueing — WorkerPool adds a backlog; after stop(), submit() throws
 * WorkerMisuseException (3032).
 *
 * Thread-safety: runs its tasks as fibers of one loop.
 *
 * Side effects: runs each submitted task in a new fiber started from the
 * event loop and settles the task's promise with its outcome.
 *
 * References: ADR-004 (Fiber-Based Worker Pool with Least-Loaded Dispatch).
 *
 * Example:
 *
 *     use KaririCode\Async\Worker\FiberWorker;
 *
 *     $worker = new FiberWorker('importer', $loop, maxConcurrentFibers: 4);
 *     $worker->submit(static fn (): int => importBatch())->then(static fn (int $rows) => print "{$rows} rows\n");
 *     $loop->run();
 *
 * @since 4.0.0
 */
final class FiberWorker implements WorkerContract
{
    public private(set) WorkerStatus $status = WorkerStatus::Idle;
    public private(set) int $activeFibers = 0;

    public function __construct(
        public readonly string $id,
        private readonly EventLoop $loop,
        private readonly int $maxConcurrentFibers = 16,
    ) {}

    /**
     * @template TResult
     *
     * @param callable(): TResult $task
     *
     * @return PromiseContract<TResult>
     */
    #[\Override]
    public function submit(callable $task): PromiseContract
    {
        if ($this->status === WorkerStatus::Stopped) {
            throw WorkerException::alreadyStopped();
        }

        if ($this->activeFibers >= $this->maxConcurrentFibers) {
            throw WorkerException::poolExhausted($this->maxConcurrentFibers);
        }

        /** @var Deferred<TResult> $deferred */
        $deferred = new Deferred($this->loop);
        ++$this->activeFibers;
        $this->status = WorkerStatus::Running;

        $this->loop->defer(function () use ($task, $deferred): void {
            $fiber = new \Fiber(function () use ($task, $deferred): void {
                try {
                    $deferred->resolve($task());
                } catch (\Throwable $error) {
                    $deferred->reject($error);
                } finally {
                    $this->release();
                }
            });

            $fiber->start(); // returns when the task finishes or first suspends
        });

        return $deferred->promise;
    }

    #[\Override]
    public function stop(): void
    {
        $this->status = WorkerStatus::Stopped;
    }

    private function release(): void
    {
        --$this->activeFibers;

        if ($this->activeFibers === 0 && $this->isRunning()) {
            $this->status = WorkerStatus::Idle;
        }
    }

    private function isRunning(): bool
    {
        return $this->status === WorkerStatus::Running;
    }
}
