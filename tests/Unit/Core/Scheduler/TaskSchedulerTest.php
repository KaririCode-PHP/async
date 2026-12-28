<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\Exception\LoopMisuseException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskScheduler::class)]
#[CoversClass(TaskDescriptor::class)]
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

    #[Test]
    public function scheduleExecutesImmediately(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $promise = $scheduler->schedule(fn() => 'done');

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame('done', $promise->wait());
    }

    #[Test]
    public function scheduleRejectsOnException(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $promise = $scheduler->schedule(fn() => throw new \RuntimeException('task fail'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    #[Test]
    public function delayReturnsDescriptor(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $executed = false;
        $descriptor = $scheduler->delay(function () use (&$executed) {
            $executed = true;
        }, 1.0);

        $this->assertStringStartsWith('task-', $descriptor->id);
        $this->assertTrue($executed); // Our mock executes immediately
    }

    #[Test]
    public function everyReturnsRecurringDescriptor(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $descriptor = $scheduler->every(fn() => null, 5.0);

        $this->assertTrue($descriptor->isRecurring());
        $this->assertSame(5.0, $descriptor->intervalSeconds);
    }

    #[Test]
    public function cancelRemovesTimer(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $descriptor = $scheduler->every(fn() => null, 1.0);
        $this->assertSame(1, $scheduler->pendingCount);

        $scheduler->cancel($descriptor);
        $this->assertSame(0, $scheduler->pendingCount);
    }

    #[Test]
    public function cancelWithUnknownDescriptorIsNoOp(): void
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

    #[Group('fail-closed')]
    #[Test]
    public function aRefusedDelayIsNotCounted(): void
    {
        $scheduler = new TaskScheduler(new LoopDriver());

        try {
            $scheduler->delay(static fn(): null => null, -1.0);
            self::fail('refused by the loop');
        } catch (LoopMisuseException $e) {
            self::assertSame(2100, $e->getCode());
        }

        self::assertSame(0, $scheduler->pendingCount);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRecurringTaskNeedsAnIntervalAboveZero(): void
    {
        $scheduler = new TaskScheduler(new LoopDriver());

        foreach ([0.0, -1.0, \INF, \NAN] as $interval) {
            try {
                $scheduler->every(static fn(): null => null, $interval);
                self::fail((string) $interval);
            } catch (InvalidConfigurationException $e) {
                self::assertSame(3002, $e->getCode());
            }
        }

        self::assertSame(0, $scheduler->pendingCount);
    }

    #[Test]
    public function tasksQueuedInOneTickShareOneDeferredCallback(): void
    {
        $loop = $this->createMock(EventLoop::class);
        $drains = [];
        $loop->expects(self::exactly(2))->method('defer')->willReturnCallback(static function (\Closure $drain) use (&$drains): string {
            $drains[] = $drain;

            return 'defer-' . \count($drains);
        });
        $scheduler = new TaskScheduler($loop);

        $results = [$scheduler->schedule(static fn(): int => 1), $scheduler->schedule(static fn(): int => 2), $scheduler->schedule(static fn(): int => 3)];
        self::assertCount(1, $drains, 'one drain for the three');
        $drains[0]();
        $scheduler->schedule(static fn(): int => 4); // after the drain ran: a new batch, a new callback

        self::assertSame([1, 2, 3], array_map(static fn($promise): mixed => $promise->wait(), $results));
        self::assertCount(2, $drains);
    }

    #[Test]
    public function aDelayedTaskIsPendingUntilItRuns(): void
    {
        $loop = new LoopDriver();
        $scheduler = new TaskScheduler($loop);
        $seen = [];

        $scheduler->delay(static function () use ($scheduler, &$seen): void {
            $seen[] = $scheduler->pendingCount;
        }, 0.01);
        $scheduler->schedule(static function () use ($scheduler, &$seen): void {
            $seen[] = $scheduler->pendingCount;
        });
        self::assertSame(2, $scheduler->pendingCount);
        $loop->run();

        self::assertSame([1, 0], $seen, 'a running task no longer counts itself');
        self::assertSame(0, $scheduler->pendingCount);
    }

    #[Test]
    public function descriptorsAreNumberedFromOneWhateverIsScheduledBetween(): void
    {
        $scheduler = new TaskScheduler($this->loop);

        $first = $scheduler->every(static fn(): null => null, 1.0);
        $scheduler->schedule(static fn(): null => null);
        $second = $scheduler->delay(static fn(): null => null, 1.0);

        self::assertSame(['task-1', 'task-2'], [$first->id, $second->id]);
    }
}
