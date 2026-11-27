<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Scheduler;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Scheduler\TaskScheduler;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\TestCase;

final class TaskSchedulerTest extends TestCase
{
    private EventLoop $loop;

    protected function setUp(): void
    {
        $this->loop = $this->createMock(EventLoop::class);
        $this->loop->method('defer')->willReturnCallback(function (callable $cb): string {
            $cb();

            return 'defer-' . mt_rand();
        });
        $this->loop->method('delay')->willReturnCallback(function (float $delay, callable $cb): string {
            // Simulate immediate execution for testing
            $cb();

            return 'delay-' . mt_rand();
        });
        $this->loop->method('repeat')->willReturnCallback(function (float $interval, callable $cb): string {
            // Don't execute repeat — just register
            return 'repeat-' . mt_rand();
        });
        $this->loop->method('cancel');
    }

    public function testScheduleExecutesImmediately(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $promise = $scheduler->schedule(fn() => 'done');

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame('done', $promise->wait());
    }

    public function testScheduleRejectsOnException(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $promise = $scheduler->schedule(fn() => throw new \RuntimeException('task fail'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testDelayReturnsDescriptor(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $executed = false;
        $descriptor = $scheduler->delay(function () use (&$executed) {
            $executed = true;
        }, 1.0);

        $this->assertStringStartsWith('task-', $descriptor->id);
        $this->assertTrue($executed); // Our mock executes immediately
    }

    public function testEveryReturnsRecurringDescriptor(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $descriptor = $scheduler->every(fn() => null, 5.0);

        $this->assertTrue($descriptor->isRecurring());
        $this->assertSame(5.0, $descriptor->intervalSeconds);
    }

    public function testCancelRemovesTimer(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $descriptor = $scheduler->every(fn() => null, 1.0);
        $this->assertSame(1, $scheduler->pendingCount);

        $scheduler->cancel($descriptor);
        $this->assertSame(0, $scheduler->pendingCount);
    }

    public function testCancelWithUnknownDescriptorIsNoOp(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $fakeDescriptor = new \KaririCode\Async\ValueObject\TaskDescriptor(
            id: 'fake-99',
            priority: \KaririCode\Async\Enum\TaskPriority::Normal,
            scheduledAt: microtime(true),
        );

        // Should not throw
        $scheduler->cancel($fakeDescriptor);
        $this->assertSame(0, $scheduler->pendingCount);
    }
}
