<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Scheduler;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Contract\Scheduler as SchedulerContract;
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\Clock\ClockInterface;

/**
 * Runs work later on the loop: on the next tick by priority, after a delay
 * or at an interval. schedule() queues a task for the next
 * tick and resolves its promise with the result; delay() and every() run
 * tasks on loop timers and return a descriptor to cancel them.
 *
 * Preconditions: delays are finite and 0 or more (the loop refuses others,
 * kariricode/eventloop 2100); intervals are finite and above 0 (3002).
 * Tasks queued before a tick runs execute by priority, first-in first-out
 * within a priority, and a task scheduled while a batch runs waits for the
 * next batch. delay() and every() tasks have no promise: their failures go
 * to onError, or to the loop's error handler, and a failing every() task then
 * keeps its schedule; with neither, run() rethrows, and the task runs again in
 * the next run() with an eventloop release that keeps a failing timer
 * (kariricode/eventloop 6.0.1 and older lose it).
 *
 * Thread-safety: one scheduler per loop.
 *
 * Side effects: registers deferred, delayed and repeating callbacks on the
 * event loop; failures go to the loop's error handler or onError.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Scheduler\TaskScheduler;
 * use KaririCode\Async\Enum\TaskPriority;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $scheduler = new TaskScheduler($loop);
 * $order = [];
 *
 * $scheduler->schedule(static function () use (&$order): void {
 *     $order[] = 'report';
 * }, TaskPriority::Low);
 * $scheduler->schedule(static function () use (&$order): void {
 *     $order[] = 'payment';
 * }, TaskPriority::High);
 * $loop->run();
 *
 * assert($order === ['payment', 'report']);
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
final class TaskScheduler implements SchedulerContract
{
    /** @var array<string, string> Timer callback IDs from EventLoop, keyed by task ID */
    private array $timerIds = [];

    /** Submission order of schedule(), FIFO within a priority */
    private int $sequence = 0;

    /** The number of the last descriptor: task-1, task-2… */
    private int $descriptors = 0;

    private int $pending = 0;

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $pendingCount {
        get => $this->pending;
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
        /** @var Deferred<TResult> $deferred PHP gives `new` no template argument, and no constructor argument names it (E-077). */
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
            /** @var array{task: callable(): mixed, deferred: Deferred<mixed>} $entry PHPStan types SplPriorityQueue::extract() for every extract flag, not the one the queue keeps (E-077). */
            $entry = $batch->extract();
            ['task' => $task, 'deferred' => $deferred] = $entry;
            --$this->pending; // pending until it starts

            try {
                $deferred->resolve($task());
            } catch (\Throwable $error) {
                $deferred->reject($error);
            }
        }
    }

    // ── Delayed scheduling ───────────────────────────────────────────────

    #[\Override]
    public function delay(callable $task, float $delaySeconds): TaskDescriptor
    {
        $descriptor = $this->createDescriptor(TaskPriority::Normal);

        // The loop refuses an invalid delay before anything is counted
        $this->timerIds[$descriptor->id] = $this->loop->delay($delaySeconds, function () use ($task, $descriptor): void {
            unset($this->timerIds[$descriptor->id]);
            --$this->pending;
            $this->runDetached($task, $descriptor);
        });
        ++$this->pending;

        return $descriptor;
    }

    // ── Recurring scheduling ─────────────────────────────────────────────

    #[\Override]
    public function every(callable $task, float $intervalSeconds): TaskDescriptor
    {
        if (!($intervalSeconds > 0.0 && is_finite($intervalSeconds))) {
            throw InvalidSettingException::notPositiveSeconds('intervalSeconds');
        }

        $descriptor = $this->createDescriptor(TaskPriority::Normal, $intervalSeconds);
        $this->timerIds[$descriptor->id] = $this->loop->repeat($intervalSeconds, function () use ($task, $descriptor): void {
            $this->runDetached($task, $descriptor);
        });
        ++$this->pending;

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
        ++$this->descriptors;

        return new TaskDescriptor(
            id: "task-{$this->descriptors}",
            priority: $priority,
            scheduledAt: (float) $this->clock->now()->format('U.u'),
            intervalSeconds: $intervalSeconds,
        );
    }

    /**
     * Run a task that has no promise to report to.
     *
     * Without onError the failure reaches the event loop, which hands it to its
     * error handler (EventLoop::handleErrorsWith()) or rethrows it from run().
     */
    private function runDetached(callable $task, TaskDescriptor $descriptor): void
    {
        try {
            $task();
        } catch (\Throwable $error) {
            if ($this->onError === null) {
                throw $error; // to the loop's error handler, or out of run()
            }

            ($this->onError)($error, $descriptor);
        }
    }
}
