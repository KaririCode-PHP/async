<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\CronExpression;
use KaririCode\Async\Core\Scheduler\CronScheduler;
use KaririCode\Async\Tests\Fixture\ManualClock;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Spec V4.3.3 §19.2: the cron reads an injected clock, so a schedule is testable at any minute. */
#[CoversClass(CronScheduler::class)]
#[CoversClass(CronExpression::class)]
final class CronClockTest extends TestCase
{
    #[Test]
    public function expressionsMatchTheInjectedClockNotTheWallClock(): void
    {
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001, clock: new ManualClock('2026-10-01 12:30:00+00:00'));
        $ran = [];
        $cron->register('30 12 * * *', static function () use (&$ran): void {
            $ran[] = '12:30';
        });
        $cron->register('31 12 * * *', static function () use (&$ran): void {
            $ran[] = '12:31';
        });

        $cron->start();
        $loop->delay(0.02, static fn() => $cron->stop());
        $loop->run();

        self::assertContains('12:30', $ran);
        self::assertNotContains('12:31', $ran);
    }
}
