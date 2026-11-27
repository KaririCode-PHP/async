<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Worker;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\WorkerException;
use KaririCode\Async\Worker\WorkerPool;
use KaririCode\EventLoop\Contract\EventLoop;
use PHPUnit\Framework\TestCase;

final class WorkerPoolTest extends TestCase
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

    public function testSubmitExecutesTask(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $promise = $pool->submit(fn() => 42);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(42, $promise->wait());
    }

    public function testSubmitPropagatesTaskException(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $promise = $pool->submit(fn() => throw new \RuntimeException('task fail'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testMultipleSubmissions(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $results = [];
        for ($i = 0; $i < 5; ++$i) {
            $val = $i;
            $results[] = $pool->submit(fn() => $val * 10)->wait();
        }

        $this->assertSame([0, 10, 20, 30, 40], $results);
    }

    public function testShutdownRejectsNewSubmissions(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);
        $pool->shutdown();

        $this->expectException(WorkerException::class);
        $pool->submit(fn() => 'too late');
    }

    public function testMetricsTracking(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $pool->submit(fn() => 'ok');
        $pool->submit(fn() => throw new \RuntimeException('fail'));

        $this->assertSame(2, $pool->totalSubmitted);
        $this->assertSame(1, $pool->totalCompleted);
        $this->assertSame(1, $pool->totalFailed);
        $this->assertSame(0, $pool->backlogSize);
    }

    public function testGetWorkerCount(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 8);
        $this->assertSame(8, $pool->workerCount);
    }
}
