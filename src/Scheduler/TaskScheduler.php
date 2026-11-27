<?php

declare(strict_types=1);

namespace KaririCode\Async\Scheduler;

use KaririCode\AsyncPrimitives\Clock\SystemClock;
use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Contract\Scheduler as SchedulerContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\Clock\ClockInterface;

/**
 * Priority-based task scheduler backed by the EventLoop.
 *
 * Supports one-shot deferred, delayed, and recurring tasks.
 * Tasks are dequeued in priority order; within the same priority, FIFO.
 *
 * Uses EventLoop timers for delay/interval, and defer() for immediate tasks.
 *
 * Preconditions: delays and intervals are in seconds; schedule() runs tasks
 * on a later tick in priority order, first-in first-out within a priority,
 * and a task scheduled while a batch runs waits for the next batch; failures
 * go to onError or to the loop's error handler.
 *
 * Thread-safety: one scheduler per loop.
 *
 * Side effects: registers deferred, delayed and repeating callbacks on the
 * event loop; failures go to the loop's error handler or onError.
 *
 * Example:
 *
 *     use KaririCode\Async\Enum\TaskPriority;
 *     use KaririCode\Async\Scheduler\TaskScheduler;
 *
 *     $scheduler = new TaskScheduler($loop);
 *     $scheduler->schedule(static fn () => print "high first\n", TaskPriority::High);
 *     $scheduler->delay(static fn () => print "a second later\n", 1.0);
 *     $loop->run();
 *
 * @since 4.0.0
 */
final class TaskScheduler implements SchedulerContract
{
    /** @var array<string, string> Timer callback IDs from EventLoop, keyed by task ID */
    private array $timerIds = [];

    private int $sequence = 0;

    private int $pending = 0;

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $pendingCount {
        get => max(0, $this->pending);
    }

    /** @var \SplPriorityQueue<array{int, int}, array{task: callable(): mixed, deferred: Deferred<mixed>}> */
    private \SplPriorityQueue $ready;
    private bool $drainScheduled = false;

    /**
     * @param (\Closure(\Throwable, TaskDescriptor): void)|null $onError Receives failures of
     *        delay() and every() tasks; without it they reach the event loop's error handler
     */
    public function __construct(
        private readonly EventLoop $loop,
        private readonly ?\Closure $onError = null,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        $this->ready = new \SplPriorityQueue();
    }

    // ── Immediate scheduling ─────────────────────────────────────────────

    /**
     * Queue a task for the next loop tick.
     *
     * Tasks queued before a tick runs execute by priority (Critical first),
     * in submission order within one priority. Tasks scheduled while a batch
     * runs wait for the next tick.
     *
     * @template TResult
     *
     * @param callable(): TResult $task
     *
     * @return PromiseContract<TResult>
     */
    #[\Override]
    public function schedule(
        callable $task,
        TaskPriority $priority = TaskPriority::Normal,
    ): PromiseContract {
        /** @var Deferred<TResult> $deferred */
        $deferred = new Deferred($this->loop);
        ++$this->pending;

        // SplPriorityQueue pops the largest priority: invert the enum (Critical = 0) and the sequence (FIFO)
        $this->ready->insert(['task' => $task(...), 'deferred' => $deferred], [-$priority->value, -++$this->sequence]);
        $this->scheduleDrain();

        return $deferred->promise;
    }

    private function scheduleDrain(): void
    {
        if ($this->drainScheduled) {
            return;
        }

        $this->drainScheduled = true;
        $this->loop->defer(function (): void {
            $this->drain();
        });
    }

    private function drain(): void
    {
        $this->drainScheduled = false;

        // Swap queues: tasks scheduled by this batch form the next one (no starvation)
        $batch = $this->ready;
        $this->ready = new \SplPriorityQueue();

        while (!$batch->isEmpty()) {
            /** @var array{task: callable(): mixed, deferred: Deferred<mixed>} $entry */
            $entry = $batch->extract();
            ['task' => $task, 'deferred' => $deferred] = $entry;

            try {
                $deferred->resolve($task());
            } catch (\Throwable $error) {
                $deferred->reject($error);
            } finally {
                --$this->pending;
            }
        }
    }

    // ── Delayed scheduling ───────────────────────────────────────────────

    #[\Override]
    public function delay(callable $task, float $delaySeconds): TaskDescriptor
    {
        $descriptor = $this->createDescriptor(TaskPriority::Normal);
        ++$this->pending;

        $callbackId = $this->loop->delay($delaySeconds, function () use ($task, $descriptor): void {
            unset($this->timerIds[$descriptor->id]);
            --$this->pending;
            $this->runDetached($task, $descriptor);
        });

        $this->timerIds[$descriptor->id] = $callbackId;

        return $descriptor;
    }

    // ── Recurring scheduling ─────────────────────────────────────────────

    #[\Override]
    public function every(callable $task, float $intervalSeconds): TaskDescriptor
    {
        $descriptor = $this->createDescriptor(TaskPriority::Normal, $intervalSeconds);
        ++$this->pending;

        $callbackId = $this->loop->repeat($intervalSeconds, function () use ($task, $descriptor): void {
            $this->runDetached($task, $descriptor);
        });

        $this->timerIds[$descriptor->id] = $callbackId;

        return $descriptor;
    }

    // ── Cancellation ─────────────────────────────────────────────────────

    #[\Override]
    public function cancel(TaskDescriptor $descriptor): void
    {
        $callbackId = $this->timerIds[$descriptor->id] ?? null;

        if ($callbackId === null) {
            return;
        }

        $this->loop->cancel($callbackId);
        unset($this->timerIds[$descriptor->id]);
        --$this->pending;
    }

    // ── Introspection ────────────────────────────────────────────────────

    // ── Helpers ──────────────────────────────────────────────────────────

    private function createDescriptor(
        TaskPriority $priority,
        ?float $intervalSeconds = null,
    ): TaskDescriptor {
        ++$this->sequence;

        return new TaskDescriptor(
            id: "task-{$this->sequence}",
            priority: $priority,
            scheduledAt: (float) $this->clock->now()->format('U.u'),
            intervalSeconds: $intervalSeconds,
        );
    }

    /**
     * Run a task that has no promise to report to.
     *
     * Without onError the failure reaches the event loop, which hands it to its
     * error handler (EventLoop::setErrorHandler()) or rethrows it from run().
     */
    private function runDetached(callable $task, TaskDescriptor $descriptor): void
    {
        if ($this->onError === null) {
            $task();

            return;
        }

        try {
            $task();
        } catch (\Throwable $error) {
            ($this->onError)($error, $descriptor);
        }
    }
}
