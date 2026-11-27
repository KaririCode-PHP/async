<?php

declare(strict_types=1);

namespace KaririCode\Async\Scheduler;

use KaririCode\AsyncPrimitives\Clock\SystemClock;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\TaskException;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\Clock\ClockInterface;

/**
 * Cron-expression task scheduler.
 *
 * Polls every second (configurable) and fires tasks whose cron
 * expression matches the current minute. Only supports 5-field
 * standard cron: minute hour day-of-month month day-of-week.
 *
 * No external dependencies — the cron parser is self-contained.
 *
 * Preconditions: expressions have five fields (minute, hour, day of month,
 * month, weekday) evaluated in UTC, and an invalid one throws
 * TaskMisuseException (3040); call start() and run the loop; schedules are
 * checked every pollIntervalSeconds, and each expression runs at most once
 * per minute.
 *
 * Thread-safety: one scheduler per loop; tasks run from that loop.
 *
 * Side effects: registers a repeating timer on the event loop that checks
 * the schedules; due tasks run from the loop, and their failures go to the
 * loop's error handler or onError.
 *
 * Example:
 *
 *     use KaririCode\Async\Scheduler\CronScheduler;
 *
 *     $cron = new CronScheduler($loop, onError: static fn (\Throwable $e) => error_log($e->getMessage()));
 *     $cron->register('15 3 * * *', static fn () => $report->refresh()); // every day at 03:15 UTC
 *     $cron->start();
 *     $loop->run();
 *
 * @since 4.0.0
 */
final class CronScheduler
{
    /** @var array<string, array{expression: string, task: callable, descriptor: TaskDescriptor}> */
    private array $jobs = [];

    private ?string $tickCallbackId = null;

    private int $lastCheckedMinute = -1;

    private int $sequence = 0;

    /**
     * @param (\Closure(\Throwable, TaskDescriptor): void)|null $onError Receives failures of cron
     *        tasks; without it they reach the event loop's error handler
     */
    public function __construct(
        private readonly EventLoop $loop,
        private readonly float $pollIntervalSeconds = 1.0,
        private readonly ?\Closure $onError = null,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {}

    // ── Registration ─────────────────────────────────────────────────────

    /**
     * Registers a cron job.
     *
     * @param string   $expression 5-field cron: "* /5 * * * *" (every 5 min)
     * @param callable $task
     */
    public function register(string $expression, callable $task): TaskDescriptor
    {
        $this->validateExpression($expression);

        ++$this->sequence;
        $descriptor = new TaskDescriptor(
            id: "cron-{$this->sequence}",
            priority: TaskPriority::Normal,
            scheduledAt: (float) $this->clock->now()->format('U.u'),
        );

        $this->jobs[$descriptor->id] = [
            'expression' => $expression,
            'task' => $task,
            'descriptor' => $descriptor,
        ];

        return $descriptor;
    }

    public function unregister(TaskDescriptor $descriptor): void
    {
        unset($this->jobs[$descriptor->id]);
    }

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function start(): void
    {
        if ($this->tickCallbackId !== null) {
            return;
        }

        $this->tickCallbackId = $this->loop->repeat(
            $this->pollIntervalSeconds,
            fn() => $this->tick(),
        );
    }

    public function stop(): void
    {
        if ($this->tickCallbackId === null) {
            return;
        }

        $this->loop->cancel($this->tickCallbackId);
        $this->tickCallbackId = null;
    }

    // ── Tick ─────────────────────────────────────────────────────────────

    private function tick(): void
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        $currentMinute = (int) $now->format('i') + (int) $now->format('G') * 60;

        // Deduplicate: only fire once per minute
        if ($currentMinute === $this->lastCheckedMinute) {
            return;
        }

        $this->lastCheckedMinute = $currentMinute;

        foreach ($this->jobs as $job) {
            if ($this->matches($job['expression'], $now)) {
                // Failures go to onError, or to the event loop's error handler
                $this->loop->defer(function () use ($job): void {
                    $this->runDetached($job['task'], $job['descriptor']);
                });
            }
        }
    }

    // ── Cron Parser ──────────────────────────────────────────────────────

    private function validateExpression(string $expression): void
    {
        $parts = preg_split('/\s+/', trim($expression));

        if ($parts === false || count($parts) !== 5) {
            throw TaskException::invalidCronExpression($expression);
        }
    }

    private function matches(string $expression, \DateTimeImmutable $now): bool
    {
        $parts = preg_split('/\s+/', trim($expression));

        if ($parts === false || count($parts) !== 5) {
            return false;
        }

        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $parts;

        return $this->fieldMatches($minute, (int) $now->format('i'), 0, 59)
            && $this->fieldMatches($hour, (int) $now->format('G'), 0, 23)
            && $this->fieldMatches($dayOfMonth, (int) $now->format('j'), 1, 31)
            && $this->fieldMatches($month, (int) $now->format('n'), 1, 12)
            && $this->fieldMatches($dayOfWeek, (int) $now->format('w'), 0, 6);
    }

    private function fieldMatches(string $field, int $value, int $min, int $max): bool
    {
        if ($field === '*') {
            return true;
        }

        return array_any(
            explode(',', $field),
            fn(string $segment): bool => $this->segmentMatches(trim($segment), $value, $min),
        );
    }

    /**
     * One list element: "a-b/n" or "*\/n" steps, "a-b" ranges, or an exact value.
     */
    private function segmentMatches(string $segment, int $value, int $min): bool
    {
        if (str_contains($segment, '/')) {
            [$range, $step] = explode('/', $segment, 2);

            return $this->stepMatches($range, (int) $step, $value, $min);
        }

        if (str_contains($segment, '-')) {
            [$from, $to] = array_map('intval', explode('-', $segment, 2));

            return $value >= $from && $value <= $to;
        }

        return (int) $segment === $value;
    }

    private function stepMatches(string $range, int $step, int $value, int $min): bool
    {
        if ($step <= 0) {
            return false;
        }

        if ($range === '*') {
            return ($value - $min) % $step === 0;
        }

        if (!str_contains($range, '-')) {
            return false;
        }

        [$from, $to] = array_map('intval', explode('-', $range, 2));

        return $value >= $from && $value <= $to && ($value - $from) % $step === 0;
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
