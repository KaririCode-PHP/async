<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Scheduler;

use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\AsyncPrimitives\Core\Clock\SystemClock;
use KaririCode\EventLoop\Contract\EventLoop;
use Psr\Clock\ClockInterface;

/**
 * Runs tasks on five-field cron expressions, evaluated in UTC: a repeating
 * timer reads the clock every pollIntervalSeconds and, once per minute,
 * runs the tasks whose expression matches that minute.
 *
 * Preconditions: an invalid expression throws InvalidConfigurationException
 * (3040) from register() (CronExpression lists the syntax); the poll
 * interval is above 0 and at most 60 seconds (3002), or minutes would be
 * skipped; call start() and run the loop. A task runs at most once per
 * minute, and a minute the loop was too busy to poll is not caught up.
 *
 * Thread-safety: one scheduler per loop; tasks run from that loop.
 *
 * Side effects: start() registers a repeating timer on the event loop; due
 * tasks run in deferred callbacks, and their failures go to onError or the
 * loop's error handler.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Scheduler\CronScheduler;
 * use KaririCode\EventLoop\LoopFactory;
 * use Psr\Clock\ClockInterface;
 *
 * $loop = LoopFactory::create();
 * $clock = new class implements ClockInterface {
 *     public function now(): DateTimeImmutable
 *     {
 *         return new DateTimeImmutable('2026-11-27 03:15 UTC');
 *     }
 * };
 * $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001, clock: $clock);
 * $runs = 0;
 *
 * $cron->register('15 3 * * *', static function () use ($cron, &$runs): void {
 *     ++$runs;
 *     $cron->stop();
 * });
 * $cron->start();
 * $loop->run();
 *
 * assert($runs === 1);
 * ```
 *
 * References: ADR-007 (Cron Expressions); ADR-005; crontab(5).
 *
 * @see https://man7.org/linux/man-pages/man5/crontab.5.html
 *
 * @since 4.0.0
 *
 * @api
 */
final class CronScheduler
{
    /** @var array<string, array{cron: CronExpression, task: \Closure(): mixed, descriptor: TaskDescriptor}> */
    private array $jobs = [];

    private ?string $tickCallbackId = null;

    /** Minutes since the Unix epoch of the last minute checked */
    private ?int $lastMinute = null;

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
    ) {
        if (!($pollIntervalSeconds > 0.0 && $pollIntervalSeconds <= 60.0)) {
            throw InvalidSettingException::pollInterval();
        }
    }

    // ── Registration ─────────────────────────────────────────────────────

    /**
     * Run $task in every minute $expression matches.
     *
     * @param callable(): mixed $task
     */
    public function register(string $expression, callable $task): TaskDescriptor
    {
        $cron = new CronExpression($expression);

        ++$this->sequence;
        $descriptor = new TaskDescriptor(
            id: 'cron-' . $this->sequence,
            priority: TaskPriority::Normal,
            scheduledAt: (float) $this->clock->now()->format('U.u'),
        );

        $this->jobs[$descriptor->id] = ['cron' => $cron, 'task' => $task(...), 'descriptor' => $descriptor];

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

        $this->tickCallbackId = $this->loop->repeat($this->pollIntervalSeconds, fn() => $this->tick());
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
        $minute = intdiv($now->getTimestamp(), 60);

        if ($minute === $this->lastMinute) {
            return; // this minute was checked already
        }

        $this->lastMinute = $minute;

        foreach ($this->jobs as $job) {
            if ($job['cron']->matches($now)) {
                $this->loop->defer(function () use ($job): void {
                    $this->runDetached($job['task'], $job['descriptor']);
                });
            }
        }
    }

    /**
     * Run a task that has no promise to report to.
     *
     * Without onError the failure reaches the event loop, which hands it to its
     * error handler (EventLoop::handleErrorsWith()) or rethrows it from run().
     *
     * @param \Closure(): mixed $task
     */
    private function runDetached(\Closure $task, TaskDescriptor $descriptor): void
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
