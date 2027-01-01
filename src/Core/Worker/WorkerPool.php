<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Worker;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\Async\ValueObject\PoolLimits;
use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Limits how many tasks are in flight and runs the urgent ones first. It is a
 * fixed set of FiberWorkers: each task goes to the worker with the fewest
 * fibers in flight, and when every worker is full it waits in a backlog,
 * by priority and then in submission order, until a slot frees up. A new
 * task never starts before a more urgent, or an equally urgent older one.
 *
 * ARFA 1.3: P3 (routes to the least-loaded worker), P5 (latency through an
 * optional MetricsCollector).
 *
 * Preconditions: a task holds its slot until its function returns or throws,
 * and when PoolLimits say so until the promise that it returns settles. Do not
 * let it wait for another task of the same pool, because when such tasks hold
 * every slot none goes on. PoolLimits also limit how many tasks wait: submit()
 * throws WorkerCapacityException (3030) for one more, whatever its priority.
 * After shutdown(), submit() throws WorkerMisuseException (3032) and the
 * backlog's promises are rejected with it; tasks in flight finish. Latency is
 * reported in milliseconds under async.worker.task.
 *
 * Thread-safety: one pool per loop; its workers are fibers of that loop.
 *
 * Side effects: hands tasks to its fiber workers, keeps submitted, completed
 * and failed totals, and reports task latency to its metrics collector. What
 * the collector throws goes to the loop's error handler, or out of run().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\Async\Enum\TaskPriority;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $pool = new WorkerPool($loop, workerCount: 2);
 *
 * $invoice = $pool->submit(static fn (): string => 'INV-42', TaskPriority::High);
 * $loop->run();
 *
 * assert($invoice->wait() === 'INV-42');
 * assert($pool->totalCompleted === 1 && $pool->totalFailed === 0);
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
final class WorkerPool
{
    /** @var non-empty-list<FiberWorker> */
    private array $workers;

    /** @var \SplPriorityQueue<array{int, int}, WorkerTask<mixed>> By priority, then in submission order */
    private \SplPriorityQueue $backlog;

    private int $backlogSequence = 0;

    private bool $stopped = false;

    public private(set) int $totalSubmitted = 0;

    public private(set) int $totalCompleted = 0;

    public private(set) int $totalFailed = 0;

    /** The most tasks that wait for a slot; null for no limit */
    private ?int $maxBacklog = null;

    public function __construct(
        private readonly EventLoop $loop,
        public readonly int $workerCount = 4,
        private readonly int $maxFibersPerWorker = 16,
        private readonly ?MetricsCollector $metrics = null,
    ) {
        if ($workerCount < 1) {
            throw InvalidSettingException::belowOne('workerCount');
        }

        $this->backlog = new \SplPriorityQueue(); // extracts the data, the default
        $this->workers = $this->workers(holdUntilSettled: false);
    }

    /** A pool with limits of its own for the tasks that wait, and for those that return a pending promise. */
    public static function within(PoolLimits $limits, EventLoop $loop, ?MetricsCollector $metrics = null): self
    {
        $pool = new self(loop: $loop, workerCount: $limits->workerCount, maxFibersPerWorker: $limits->maxFibersPerWorker, metrics: $metrics);
        $pool->maxBacklog = $limits->maxBacklog;
        $pool->workers = $pool->workers($limits->holdUntilSettled);

        return $pool;
    }

    /** @return non-empty-list<FiberWorker> */
    private function workers(bool $holdUntilSettled): array
    {
        $workers = [];
        $index = 0;

        do {
            $workers[] = new FiberWorker(id: 'worker-' . $index, loop: $this->loop, maxConcurrentFibers: $this->maxFibersPerWorker, holdUntilSettled: $holdUntilSettled);
        } while (++$index < $this->workerCount);

        return $workers;
    }

    // ── Task Submission ──────────────────────────────────────────────────

    /**
     * Submits a task for execution by the least-loaded worker.
     *
     * @template TResult
     *
     * @param callable(): TResult $task
     *
     * @return PromiseContract<TResult>
     */
    public function submit(
        callable $task,
        TaskPriority $priority = TaskPriority::Normal,
    ): PromiseContract {
        if ($this->stopped) {
            throw WorkerMisuseException::stopped();
        }

        $this->drainBacklog(); // a slot that has just become free counts

        if ($this->maxBacklog !== null && $this->backlog->count() >= $this->maxBacklog && $this->isFull($this->leastLoaded())) {
            throw WorkerCapacityException::backlogFull($this->maxBacklog);
        }

        ++$this->totalSubmitted;
        /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $deferred = new Deferred($this->loop);

        // Every task goes through the backlog, so none overtakes one that waits, not even when a slot has just become free.
        // The largest priority leaves first: Critical (0) before Idle (4), then the earliest submitted
        $this->backlog->insert(new WorkerTask(callable: $task, deferred: $deferred, priority: $priority), [-$priority->value, -++$this->backlogSequence]);
        $this->drainBacklog();

        return $deferred->promise;
    }

    // ── Worker Selection ─────────────────────────────────────────────────

    /** The worker with the fewest fibers in flight; the first such one on a tie. */
    private function leastLoaded(): FiberWorker
    {
        $best = $this->workers[0];

        foreach ($this->workers as $worker) {
            if ($worker->activeFibers < $best->activeFibers) {
                $best = $worker;
            }
        }

        return $best;
    }

    private function isFull(FiberWorker $worker): bool
    {
        return $worker->activeFibers >= $this->maxFibersPerWorker;
    }

    /**
     * @template TResult
     *
     * @param callable(): TResult $task
     * @param Deferred<TResult>   $deferred
     */
    private function dispatch(FiberWorker $worker, callable $task, Deferred $deferred): void
    {
        $start = (int) hrtime(true);

        $worker->submit($task)->then(
            function (mixed $result) use ($deferred, $start): void {
                ++$this->totalCompleted;
                $this->recordLatency($start);
                $deferred->resolve($result);
                $this->drainBacklog();
            },
            function (\Throwable $reason) use ($deferred, $start): void {
                ++$this->totalFailed;
                $this->recordLatency($start);
                $deferred->reject($reason);
                $this->drainBacklog();
            },
        );
    }

    // ── Backlog Drain ────────────────────────────────────────────────────

    private function drainBacklog(): void
    {
        while (!$this->backlog->isEmpty()) {
            $worker = $this->leastLoaded();

            if ($this->isFull($worker)) {
                break;
            }

            /** @var WorkerTask<mixed> $workerTask PHPStan types SplPriorityQueue::extract() for every extract flag, not the one the queue keeps (E-077). */
            $workerTask = $this->backlog->extract();
            $this->dispatch(worker: $worker, task: $workerTask->execute(...), deferred: $workerTask->deferred);
        }
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    /**
     * Stops the pool: later submissions throw WorkerMisuseException (3032),
     * the backlog is rejected with it, and the tasks already running finish.
     */
    public function shutdown(): void
    {
        $this->stopped = true; // the workers are the pool's own: nothing else submits to them

        while (!$this->backlog->isEmpty()) {
            /** @var WorkerTask<mixed> $task PHPStan types SplPriorityQueue::extract() for every extract flag, not the one the queue keeps (E-077). */
            $task = $this->backlog->extract();
            $task->deferred->reject(WorkerMisuseException::stopped());
        }
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    /**
     * Reports in a microtask, outside the promise handler that calls it: what the collector throws goes to the loop,
     * and neither the outcome of the task nor the backlog waits for it.
     *
     * @param int $start hrtime(true) when the task was dispatched, in nanoseconds
     */
    private function recordLatency(int $start): void
    {
        $metrics = $this->metrics;

        if ($metrics !== null) {
            $milliseconds = (float) ((int) hrtime(true) - $start) / 1e6;
            $this->loop->queue(static fn() => $metrics->recordLatency('async.worker.task', $milliseconds));
        }
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $backlogSize {
        get => $this->backlog->count();
    }
}
