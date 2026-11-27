<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Worker;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Enum\WorkerStatus;
use KaririCode\Async\Exception\WorkerException;
use KaririCode\Async\Worker\FiberWorker;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\TestCase;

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
        $this->expectException(WorkerException::class);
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
}
