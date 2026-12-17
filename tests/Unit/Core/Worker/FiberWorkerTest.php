<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Worker;

use KaririCode\Async\Core\Worker\FiberWorker;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Enum\WorkerStatus;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FiberWorker::class)]
#[CoversClass(WorkerMisuseException::class)]
final class FiberWorkerTest extends TestCase
{
    private EventLoop $loop;

    protected function setUp(): void
    {
        $this->loop = $this->createMock(EventLoop::class);
        $this->loop->method('defer')->willReturnCallback(function (callable $cb): string {
            $cb();

            return 'cb-' . mt_rand();
        });
    }

    public function testGetId(): void
    {
        $worker = new FiberWorker('worker-0', $this->loop);
        $this->assertSame('worker-0', $worker->id);
    }

    public function testInitialStatusIsIdle(): void
    {
        $worker = new FiberWorker('w', $this->loop);
        $this->assertSame(WorkerStatus::Idle, $worker->status);
    }

    public function testSubmitExecutesAndReturnsResult(): void
    {
        $worker = new FiberWorker('w', $this->loop);

        $promise = $worker->submit(fn() => 'hello');

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame('hello', $promise->wait());
    }

    public function testSubmitPropagatesException(): void
    {
        $worker = new FiberWorker('w', $this->loop);

        $promise = $worker->submit(fn() => throw new \RuntimeException('crash'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testStopPreventsNewSubmissions(): void
    {
        $worker = new FiberWorker('w', $this->loop);
        $worker->stop();

        $this->assertSame(WorkerStatus::Stopped, $worker->status);
        $this->expectException(WorkerMisuseException::class);
        $worker->submit(fn() => 'nope');
    }

    public function testActiveFibersCountAfterCompletion(): void
    {
        $worker = new FiberWorker('w', $this->loop);

        $worker->submit(fn() => 'a');
        $worker->submit(fn() => 'b');

        // Both completed synchronously via mock defer
        $this->assertSame(0, $worker->activeFibers);
        $this->assertSame(WorkerStatus::Idle, $worker->status);
    }

    public function testAConcurrencyBelowOneIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3002);

        new FiberWorker('w', $this->loop, 0);
    }

    public function testTheWorkerIsIdleOnlyOnceItsLastFiberEnds(): void
    {
        $worker = new FiberWorker('w', $this->loop);
        $parked = [];
        $park = static function () use (&$parked): string {
            $parked[] = \Fiber::getCurrent() ?? throw new \LogicException('runs in a fiber');
            \Fiber::suspend();

            return 'done';
        };

        $worker->submit($park);
        $worker->submit($park);
        self::assertSame([2, WorkerStatus::Running], [$worker->activeFibers, $worker->status]);
        $parked[0]->resume();
        self::assertSame([1, WorkerStatus::Running], [$worker->activeFibers, $worker->status], 'one fiber still in flight');
        $parked[1]->resume();

        self::assertSame([0, WorkerStatus::Idle], [$worker->activeFibers, $worker->status]);
    }

    public function testAWorkerStoppedWhileBusyStaysStopped(): void
    {
        $worker = new FiberWorker('w', $this->loop);
        $parked = null;
        $worker->submit(static function () use (&$parked): void {
            $parked = \Fiber::getCurrent() ?? throw new \LogicException('runs in a fiber');
            \Fiber::suspend();
        });

        $worker->stop();
        self::assertInstanceOf(\Fiber::class, $parked);
        $parked->resume();

        self::assertSame([0, WorkerStatus::Stopped], [$worker->activeFibers, $worker->status]);
    }

    public function testSixteenFibersByDefault(): void
    {
        $worker = new FiberWorker('w', $this->loop);
        $parked = [];

        for ($i = 0; $i < 16; ++$i) {
            $worker->submit(static function () use (&$parked): void {
                $parked[] = \Fiber::getCurrent();
                \Fiber::suspend();
            });
        }

        $this->expectException(WorkerCapacityException::class);
        $this->expectExceptionCode(3030);
        $worker->submit(static fn(): null => null);
    }

    public function testAFiberNothingCanResumeGivesItsSlotBackWhenDestroyed(): void
    {
        $worker = new FiberWorker('w', $this->loop, 1);

        // Nothing keeps the fiber once it suspends: PHP destroys it and runs its finally blocks
        $promise = $worker->submit(static function (): void {
            \Fiber::suspend();
        });

        self::assertSame([0, WorkerStatus::Idle], [$worker->activeFibers, $worker->status]);
        self::assertSame(PromiseState::Pending, $promise->state, 'its promise never settles');
        self::assertSame('free again', $worker->submit(static fn(): string => 'free again')->wait());
    }
}
