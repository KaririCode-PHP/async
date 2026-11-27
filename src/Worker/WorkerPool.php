<?php

declare(strict_types=1);

namespace KaririCode\Async\Worker;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\WorkerException;
use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Pool of FiberWorkers with least-loaded dispatch and priority scheduling.
 *
 * Manages a fixed set of workers. Tasks are dispatched to the worker
 * with the fewest active fibers (least-loaded). When all workers are
 * at max capacity, tasks queue in a priority-sorted backlog and are
 * drained as workers become available.
 *
 * ARFA 1.3 compliance:
 *   P3 — Adaptive: routes to least-loaded worker.
 *   P5 — Observable: optional MetricsCollector integration.
 *
 * Preconditions: tasks go to the least-loaded worker and, when every worker
 * is full, wait in a priority backlog; after shutdown(), submit() throws
 * WorkerMisuseException (3032); latency is reported in milliseconds.
 *
 * Thread-safety: one pool per loop; its workers are fibers of that loop.
 *
 * Side effects: hands tasks to its fiber workers, keeps submitted, completed
 * and failed totals, and reports task latency to its metrics collector.
 *
 * References: ADR-004 (Fiber-Based Worker Pool with Least-Loaded Dispatch).
 *
 * Example:
 *
 *     use KaririCode\Async\Enum\TaskPriority;
 *     use KaririCode\Async\Worker\WorkerPool;
 *
 *     $pool = new WorkerPool($loop, workerCount: 4);
 *     $pool->submit(static fn (): string => render($page), TaskPriority::High)
 *         ->then(static fn (string $html) => print $html);
 *     $loop->run();
 *     printf("%d done, %d failed\n", $pool->totalCompleted, $pool->totalFailed);
 *
 * @since 4.0.0
 */
final class WorkerPool
{
    /** @var list<FiberWorker> */
    private array $workers = [];

    /** @var \SplPriorityQueue<int, WorkerTask<mixed>> */
    private \SplPriorityQueue $backlog;

    private bool $stopped = false;

    public private(set) int $totalSubmitted = 0;

    public private(set) int $totalCompleted = 0;

    public private(set) int $totalFailed = 0;

    public function __construct(
        private readonly EventLoop $loop,
        public readonly int $workerCount = 4,
        private readonly int $maxFibersPerWorker = 16,
        private readonly ?MetricsCollector $metrics = null,
    ) {
        $this->backlog = new \SplPriorityQueue();
        $this->backlog->setExtractFlags(\SplPriorityQueue::EXTR_DATA);

        for ($i = 0; $i < $this->workerCount; ++$i) {
            $this->workers[] = new FiberWorker(
                id: "worker-{$i}",
                loop: $this->loop,
                maxConcurrentFibers: $this->maxFibersPerWorker,
            );
        }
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
            throw WorkerException::alreadyStopped();
        }

        ++$this->totalSubmitted;
        /** @var Deferred<TResult> $deferred */
        $deferred = new Deferred($this->loop);

        $worker = $this->selectWorker();

        if ($worker !== null && $worker->activeFibers < $this->maxFibersPerWorker) {
            $this->dispatch($worker, $task, $deferred);
        } else {
            // Backlog — priority queue (lower enum value = higher priority)
            $workerTask = new WorkerTask($task, $deferred, $priority, hrtime(true) / 1_000_000_000);
            $this->backlog->insert($workerTask, -$priority->value);
        }

        return $deferred->promise;
    }

    // ── Worker Selection ─────────────────────────────────────────────────

    /**
     * Least-loaded selection: picks the active worker with fewest fibers.
     */
    private function selectWorker(): ?FiberWorker
    {
        $best = null;
        $bestLoad = PHP_INT_MAX;

        foreach ($this->workers as $worker) {
            if (!$worker->status->isActive()) {
                continue;
            }

            $load = $worker->activeFibers;

            if ($load < $bestLoad) {
                $bestLoad = $load;
                $best = $worker;
            }
        }

        return $best;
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
            $worker = $this->selectWorker();

            if ($worker === null || $worker->activeFibers >= $this->maxFibersPerWorker) {
                break;
            }

            /** @var WorkerTask<mixed> $workerTask */
            $workerTask = $this->backlog->extract();
            $this->dispatch($worker, $workerTask->execute(...), $workerTask->deferred);
        }
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    /**
     * Gracefully stops all workers. Pending backlog tasks are rejected.
     */
    public function shutdown(): void
    {
        $this->stopped = true;

        foreach ($this->workers as $worker) {
            $worker->stop();
        }

        // Reject remaining backlog
        while (!$this->backlog->isEmpty()) {
            /** @var WorkerTask<mixed> $task */
            $task = $this->backlog->extract();
            $task->deferred->reject(WorkerException::alreadyStopped());
        }
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    private function recordLatency(int $start): void
    {
        if ($this->metrics === null) {
            return;
        }

        $latencyMs = ((int) hrtime(true) - $start) / 1_000_000;
        $this->metrics->recordLatency('async.worker.task', $latencyMs);
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $backlogSize {
        get => $this->backlog->count();
    }
}
