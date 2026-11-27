<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Scheduler;

use KaririCode\Async\Scheduler\CronScheduler;
use KaririCode\Async\Scheduler\TaskScheduler;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\TestCase;

final class DetachedTaskFailureTest extends TestCase
{
    public function testDelayedTaskFailureReachesTheLoopErrorHandler(): void
    {
        $loop = new LoopDriver();
        $errors = [];
        $loop->setErrorHandler(static function (\Throwable $e) use (&$errors): void {
            $errors[] = $e->getMessage();
        });

        (new TaskScheduler($loop))->delay(static fn() => throw new \RuntimeException('late failure'), 0.001);
        $loop->run();

        self::assertSame(['late failure'], $errors);
    }

    public function testRecurringTaskFailuresAreReportedAndTheTaskKeepsRunning(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $failures = 0;
        $descriptor = null;
        $loop->setErrorHandler(static function () use (&$failures, &$descriptor, $scheduler): void {
            if (++$failures === 3 && $descriptor instanceof TaskDescriptor) {
                $scheduler->cancel($descriptor);
            }
        });

        $descriptor = $scheduler->every(static fn() => throw new \RuntimeException('tick failed'), 0.001);
        $loop->run();

        self::assertSame(3, $failures);
    }

    public function testOnErrorReceivesTheFailureAndItsTaskInsteadOfTheLoop(): void
    {
        $loop = new LoopDriver();
        $loopErrors = 0;
        $loop->setErrorHandler(static function () use (&$loopErrors): void {
            ++$loopErrors;
        });
        $reported = [];
        $scheduler = new TaskScheduler($loop, onError: static function (\Throwable $e, TaskDescriptor $task) use (&$reported): void {
            $reported[] = [$e->getMessage(), $task->id];
        });

        $descriptor = $scheduler->delay(static fn() => throw new \RuntimeException('handled'), 0.001);
        $loop->run();

        self::assertSame([['handled', $descriptor->id]], $reported);
        self::assertSame(0, $loopErrors);
    }

    public function testWithoutAnyHandlerTheFailureEscapesRun(): void
    {
        $loop = new LoopDriver();
        (new TaskScheduler($loop))->delay(static fn() => throw new \RuntimeException('nobody listens'), 0.001);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('nobody listens');
        $loop->run();
    }

    public function testCronTaskFailureReachesTheLoopErrorHandler(): void
    {
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001);
        $errors = [];
        $loop->setErrorHandler(static function (\Throwable $e) use (&$errors, $cron): void {
            $errors[] = $e->getMessage();
            $cron->stop();
        });

        $cron->register('* * * * *', static fn() => throw new \RuntimeException('cron failure'));
        $cron->start();
        $loop->run();

        self::assertSame(['cron failure'], $errors);
    }

    public function testCronOnErrorReceivesTheFailure(): void
    {
        $loop = new LoopDriver();
        $reported = [];
        $cron = null;
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001, onError: static function (\Throwable $e, TaskDescriptor $task) use (&$reported, &$cron): void {
            $reported[] = $e->getMessage();
            $cron?->stop();
        });

        $cron->register('* * * * *', static fn() => throw new \RuntimeException('cron handled'));
        $cron->start();
        $loop->run();

        self::assertSame(['cron handled'], $reported);
    }
}
