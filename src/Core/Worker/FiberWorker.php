<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Worker;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Contract\Worker as WorkerContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\WorkerStatus;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Runs each submitted task in a fiber of its own, started from a loop
 * callback. A task that waits — on a channel or an event-loop suspension —
 * suspends its fiber and the loop runs other tasks meanwhile; the promise
 * submit() returns settles with the task's result or error.
 *
 * Preconditions: at most maxConcurrentFibers tasks are in flight, counted
 * from submit() until the task ends, so a burst in one tick is capped too:
 * submit() beyond that throws WorkerCapacityException (3030) instead of
 * queueing — WorkerPool adds a backlog. A task ends when its function returns
 * or throws: a pending promise that it returns holds no slot, so call wait()
 * in the task to count that operation too. After stop(), submit() throws
 * WorkerMisuseException (3032); tasks in flight finish. A task that waits
 * forever keeps its slot.
 *
 * Thread-safety: runs its tasks as fibers of one loop.
 *
 * Side effects: runs each submitted task in a new fiber started from the
 * event loop and settles the task's promise with its outcome.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $worker = new FiberWorker('importer', $loop, maxConcurrentFibers: 4);
 *
 * $rows = $worker->submit(static fn (): int => count(['A-1', 'A-2', 'A-3']));
 *
 * assert($worker->activeFibers === 1);
 * assert($rows->wait() === 3);
 * ```
 *
 * References: ADR-004 (Fiber-Based Worker Pool); ADR-002 (CSP-Style
 * Channels); ADR-005; ADR-006 (Waiting and Errors on kariricode/eventloop
 * 4.2); PHP manual, Fibers.
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 *
 * @since 4.0.0
 *
 * @api
 */
final class FiberWorker implements WorkerContract
{
    public private(set) WorkerStatus $status = WorkerStatus::Idle;
    public private(set) int $activeFibers = 0;

    public function __construct(
        public readonly string $id,
        private readonly EventLoop $loop,
        private readonly int $maxConcurrentFibers = 16,
    ) {
        if ($maxConcurrentFibers < 1) {
            throw InvalidSettingException::belowOne('maxConcurrentFibers');
        }
    }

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
            throw WorkerMisuseException::stopped();
        }

        if ($this->activeFibers >= $this->maxConcurrentFibers) {
            throw WorkerCapacityException::atCapacity($this->maxConcurrentFibers);
        }

        /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
