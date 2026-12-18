<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\CronScheduler;
use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskScheduler::class)]
#[CoversClass(CronScheduler::class)]
final class DetachedTaskFailureTest extends TestCase
{
    #[Test]
    public function delayedTaskFailureReachesTheLoopErrorHandler(): void
    {
        $loop = new LoopDriver();
        $errors = [];
        $loop->handleErrorsWith(static function (\Throwable $e) use (&$errors): void {
            $errors[] = $e->getMessage();
        });

        (new TaskScheduler($loop))->delay(static fn() => throw new \RuntimeException('late failure'), 0.001);
        $loop->run();

        self::assertSame(['late failure'], $errors);
    }

    #[Test]
    public function recurringTaskFailuresAreReportedAndTheTaskKeepsRunning(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $failures = 0;
        /** @var \SplObjectStorage<TaskDescriptor, null> $descriptors */
        $descriptors = new \SplObjectStorage();
        $loop->handleErrorsWith(static function () use (&$failures, $descriptors, $scheduler): void {
            if (++$failures === 3) {
                foreach ($descriptors as $descriptor) {
                    $scheduler->cancel($descriptor);
                }
            }
        });

        $descriptors[$scheduler->every(static fn() => throw new \RuntimeException('tick failed'), 0.001)] = null; // attach() is deprecated in PHP 8.5
        $loop->run();

        self::assertSame(3, $failures);
    }

    #[Test]
    public function onErrorReceivesTheFailureAndItsTaskInsteadOfTheLoop(): void
    {
        $loop = new LoopDriver();
        $loopErrors = 0;
        $loop->handleErrorsWith(static function () use (&$loopErrors): void {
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

    #[Test]
    public function withoutAnyHandlerTheFailureEscapesRun(): void
    {
        $loop = new LoopDriver();
        (new TaskScheduler($loop))->delay(static fn() => throw new \RuntimeException('nobody listens'), 0.001);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('nobody listens');
        $loop->run();
    }

    #[Test]
    public function cronTaskFailureReachesTheLoopErrorHandler(): void
    {
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001);
        $errors = [];
        $loop->handleErrorsWith(static function (\Throwable $e) use (&$errors, $cron): void {
            $errors[] = $e->getMessage();
            $cron->stop();
        });

        $cron->register('* * * * *', static fn() => throw new \RuntimeException('cron failure'));
        $cron->start();
        $loop->run();

        self::assertSame(['cron failure'], $errors);
    }

    #[Test]
    public function cronOnErrorReceivesTheFailure(): void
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
