<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskScheduler::class)]
final class TaskSchedulerPriorityTest extends TestCase
{
    #[Test]
    public function tasksQueuedInOneTickRunByPriority(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $order = [];

        foreach ([TaskPriority::Low, TaskPriority::Critical, TaskPriority::Normal, TaskPriority::High] as $priority) {
            $scheduler->schedule(static function () use (&$order, $priority): void {
                $order[] = $priority->name;
            }, $priority);
        }
        $loop->run();

        self::assertSame(['Critical', 'High', 'Normal', 'Low'], $order);
        self::assertSame(0, $scheduler->pendingCount);
    }

    #[Test]
    public function samePriorityKeepsSubmissionOrder(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $order = [];

        foreach (['a', 'b', 'c'] as $name) {
            $scheduler->schedule(static function () use (&$order, $name): void {
                $order[] = $name;
            });
        }
        $loop->run();

        self::assertSame(['a', 'b', 'c'], $order);
    }

    #[Test]
    public function tasksScheduledWhileABatchRunsWaitForTheNextTick(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $order = [];

        $scheduler->schedule(static function () use ($scheduler, &$order): void {
            $order[] = 'first';
            $scheduler->schedule(static function () use (&$order): void {
                $order[] = 'critical, but scheduled later';
            }, TaskPriority::Critical);
        }, TaskPriority::Low);
        $scheduler->schedule(static function () use (&$order): void {
            $order[] = 'second';
        }, TaskPriority::Idle);
        $loop->run();

        self::assertSame(['first', 'second', 'critical, but scheduled later'], $order);
    }

    #[Test]
    public function thePromiseSettlesWithTheTaskOutcome(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $outcomes = [];

        $scheduler->schedule(static fn(): int => 42)->then(static function (int $value) use (&$outcomes): void {
            $outcomes[] = $value;
        });
        $scheduler->schedule(static fn() => throw new \RuntimeException('boom'))->catch(static function (\Throwable $e) use (&$outcomes): void {
            $outcomes[] = $e->getMessage();
        });
        $loop->run();

        self::assertSame([42, 'boom'], $outcomes);
    }
}
