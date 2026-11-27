<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Scheduler;

use KaririCode\Async\Exception\TaskException;
use KaririCode\Async\Scheduler\CronScheduler;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\TestCase;

final class CronSchedulerTest extends TestCase
{
    private EventLoop $loop;

    protected function setUp(): void
    {
        $this->loop = $this->createMock(EventLoop::class);
        $this->loop->method('repeat')->willReturn('timer-1');
        $this->loop->method('cancel');
        $this->loop->method('defer')->willReturnCallback(function (callable $cb): string {
            $cb();

            return 'cb-1';
        });
    }

    public function testRegisterValidExpression(): void
    {
        $cron = new CronScheduler($this->loop);

        $descriptor = $cron->register('*/5 * * * *', fn() => null);

        $this->assertStringStartsWith('cron-', $descriptor->id);
    }

    public function testRegisterInvalidExpressionThrows(): void
    {
        $cron = new CronScheduler($this->loop);

        $this->expectException(TaskException::class);
        $cron->register('invalid', fn() => null);
    }

    public function testRegisterTooFewFieldsThrows(): void
    {
        $cron = new CronScheduler($this->loop);

        $this->expectException(TaskException::class);
        $cron->register('* * *', fn() => null);
    }

    public function testRegisterTooManyFieldsThrows(): void
    {
        $cron = new CronScheduler($this->loop);

        $this->expectException(TaskException::class);
        $cron->register('* * * * * *', fn() => null);
    }

    public function testUnregisterRemovesJob(): void
    {
        $cron = new CronScheduler($this->loop);

        $descriptor = $cron->register('0 * * * *', fn() => null);
        $cron->unregister($descriptor);

        // No assertion needed — just ensure no error
        $this->assertTrue(true);
    }

    public function testStartAndStop(): void
    {
        $cron = new CronScheduler($this->loop);

        $cron->start();
        $cron->stop();

        // Double stop is safe
        $cron->stop();
        $this->assertTrue(true);
    }

    public function testDoubleStartIsIdempotent(): void
    {
        $repeatCount = 0;
        $loop = $this->createMock(EventLoop::class);
        $loop->method('repeat')->willReturnCallback(function () use (&$repeatCount): string {
            ++$repeatCount;

            return 'timer-' . $repeatCount;
        });
        $loop->method('cancel');

        $cron = new CronScheduler($loop);
        $cron->start();
        $cron->start(); // Should not register second timer

        $this->assertSame(1, $repeatCount);
    }

    // ── Cron expression matching (unit tests via reflection) ──────

    public function testWildcardMatchesAll(): void
    {
        $this->assertTrue($this->fieldMatches('*', 0, 0, 59));
        $this->assertTrue($this->fieldMatches('*', 30, 0, 59));
        $this->assertTrue($this->fieldMatches('*', 59, 0, 59));
    }

    public function testExactMatch(): void
    {
        $this->assertTrue($this->fieldMatches('15', 15, 0, 59));
        $this->assertFalse($this->fieldMatches('15', 16, 0, 59));
    }

    public function testListMatch(): void
    {
        $this->assertTrue($this->fieldMatches('1,5,10', 5, 0, 59));
        $this->assertFalse($this->fieldMatches('1,5,10', 6, 0, 59));
    }

    public function testRangeMatch(): void
    {
        $this->assertTrue($this->fieldMatches('5-10', 5, 0, 59));
        $this->assertTrue($this->fieldMatches('5-10', 7, 0, 59));
        $this->assertTrue($this->fieldMatches('5-10', 10, 0, 59));
        $this->assertFalse($this->fieldMatches('5-10', 4, 0, 59));
        $this->assertFalse($this->fieldMatches('5-10', 11, 0, 59));
    }

    public function testStepFromWildcard(): void
    {
        $this->assertTrue($this->fieldMatches('*/15', 0, 0, 59));
        $this->assertTrue($this->fieldMatches('*/15', 15, 0, 59));
        $this->assertTrue($this->fieldMatches('*/15', 30, 0, 59));
        $this->assertTrue($this->fieldMatches('*/15', 45, 0, 59));
        $this->assertFalse($this->fieldMatches('*/15', 10, 0, 59));
    }

    public function testStepFromRange(): void
    {
        $this->assertTrue($this->fieldMatches('1-10/3', 1, 0, 59));
        $this->assertTrue($this->fieldMatches('1-10/3', 4, 0, 59));
        $this->assertTrue($this->fieldMatches('1-10/3', 7, 0, 59));
        $this->assertTrue($this->fieldMatches('1-10/3', 10, 0, 59));
        $this->assertFalse($this->fieldMatches('1-10/3', 2, 0, 59));
        $this->assertFalse($this->fieldMatches('1-10/3', 11, 0, 59));
    }

    // ── Helper to test private fieldMatches via reflection ────────

    private function fieldMatches(string $field, int $value, int $min, int $max): bool
    {
        $cron = new CronScheduler($this->loop);
        $method = new \ReflectionMethod($cron, 'fieldMatches');

        return $method->invoke($cron, $field, $value, $min, $max);
    }
}
