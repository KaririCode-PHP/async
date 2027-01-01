<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Worker;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\Worker\WorkerPool;
use KaririCode\Async\Core\Worker\WorkerTask;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\Async\ValueObject\PoolLimits;
use KaririCode\AsyncPrimitives\Contract\MetricsCollector;
use KaririCode\AsyncPrimitives\Core\Monitor\InMemoryMetricsCollector;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkerPool::class)]
#[CoversClass(WorkerTask::class)]
#[CoversClass(WorkerMisuseException::class)]
#[CoversClass(WorkerCapacityException::class)]
#[CoversClass(InvalidSettingException::class)]
#[CoversClass(PoolLimits::class)]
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

    #[Test]
    public function submitExecutesTask(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $promise = $pool->submit(fn() => 42);

        $this->assertSame(PromiseState::Fulfilled, $promise->state);
        $this->assertSame(42, $promise->wait());
    }

    #[Test]
    public function submitPropagatesTaskException(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $promise = $pool->submit(fn() => throw new \RuntimeException('task fail'));

        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    #[Test]
    public function multipleSubmissions(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $results = [];
        for ($i = 0; $i < 5; ++$i) {
            $val = $i;
            $results[] = $pool->submit(fn() => $val * 10)->wait();
        }

        $this->assertSame([0, 10, 20, 30, 40], $results);
    }

    #[Group('fail-closed')]
    #[Test]
    public function shutdownRejectsNewSubmissions(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);
        $pool->shutdown();

        $this->expectException(WorkerMisuseException::class);
        $pool->submit(fn() => 'too late');
    }

    #[Test]
    public function metricsTracking(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 2);

        $pool->submit(fn() => 'ok');
        $pool->submit(fn() => throw new \RuntimeException('fail'));

        $this->assertSame(2, $pool->totalSubmitted);
        $this->assertSame(1, $pool->totalCompleted);
        $this->assertSame(1, $pool->totalFailed);
        $this->assertSame(0, $pool->backlogSize);
    }

    #[Test]
    public function getWorkerCount(): void
    {
        $pool = new WorkerPool($this->loop, workerCount: 8);
        $this->assertSame(8, $pool->workerCount);
    }

    #[Test]
    public function theBacklogRunsByPriorityThenInSubmissionOrder(): void
    {
        $loop = new LoopDriver();
        $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1);
        $order = [];
        $task = static function (string $name) use (&$order): \Closure {
            return static function () use ($name, &$order): void {
                $order[] = $name;
            };
        };

        $pool->submit($task('running'));
        foreach (['low-1', 'normal-1', 'low-2', 'normal-2', 'normal-3'] as $name) {
            $pool->submit($task($name), str_starts_with($name, 'low') ? TaskPriority::Low : TaskPriority::Normal);
        }
        $pool->submit($task('critical'), TaskPriority::Critical);
        self::assertSame(6, $pool->backlogSize);

        $loop->run();

        self::assertSame(['running', 'critical', 'normal-1', 'normal-2', 'normal-3', 'low-1', 'low-2'], $order);
        self::assertSame(7, $pool->totalCompleted);
    }

    #[Test]
    public function aNewTaskNeverOvertakesTheOnesThatWait(): void
    {
        $loop = new LoopDriver();
        $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1);
        $order = [];
        $submit = static function (string $name, TaskPriority $priority) use ($pool, &$order): void {
            $pool->submit(static function () use ($name, &$order): void {
                $order[] = $name;
            }, $priority);
        };

        $submit('first', TaskPriority::Normal);
        $submit('waits, idle', TaskPriority::Idle);
        $submit('waits, critical', TaskPriority::Critical);
        $loop->defer(static fn() => $submit('new, idle', TaskPriority::Idle)); // the first one has ended: its slot is free
        $loop->run();

        self::assertSame(['first', 'waits, critical', 'waits, idle', 'new, idle'], $order);
    }

    #[Group('fail-closed')]
    #[Test]
    public function shutdownRejectsTheBacklog(): void
    {
        $loop = new LoopDriver();
        $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1);
        $pool->submit(static fn(): string => 'runs');
        $queued = $pool->submit(static fn(): string => 'never');

        $pool->shutdown();
        $loop->run();

        $this->expectException(WorkerMisuseException::class);
        $this->expectExceptionCode(3032);
        $queued->wait();
    }

    #[Test]
    public function taskLatencyIsReportedToTheMetricsCollector(): void
    {
        $loop = new LoopDriver();
        $metrics = new InMemoryMetricsCollector();
        $pool = new WorkerPool($loop, workerCount: 1, metrics: $metrics);

        $pool->submit(static fn(): string => 'ok');
        $pool->submit(static fn(): never => throw new \RuntimeException('failed'))->catch(static fn(): null => null);
        $loop->run();

        self::assertSame(2, $metrics->tracker('async.worker.task')?->count());
        self::assertSame([1, 1, 2], [$pool->totalCompleted, $pool->totalFailed, $pool->totalSubmitted]);
    }

    #[Test]
    public function aCollectorThatThrowsHoldsUpNeitherTheResultsNorTheBacklog(): void
    {
        $loop = new LoopDriver();
        $reported = [];
        $loop->handleErrorsWith(static function (\Throwable $error) use (&$reported): void {
            $reported[] = $error->getMessage();
        });
        $metrics = $this->createStub(MetricsCollector::class);
        $metrics->method('recordLatency')->willThrowException(new \RuntimeException('no metrics today'));
        $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1, metrics: $metrics);

        $first = $pool->submit(static fn(): string => 'first');
        $failed = $pool->submit(static fn(): never => throw new \DomainException('the task failed'));
        $last = $pool->submit(static fn(): string => 'last');
        $loop->run();

        self::assertSame([PromiseState::Fulfilled, PromiseState::Rejected, PromiseState::Fulfilled], [$first->state, $failed->state, $last->state]);
        self::assertSame(0, $pool->backlogSize);
        self::assertSame(['no metrics today', 'no metrics today', 'no metrics today'], $reported, 'the loop hears of it');
    }

    #[Group('fail-closed')]
    #[Test]
    public function countsBelowOneAreRefused(): void
    {
        foreach ([['workerCount' => 0], ['maxFibersPerWorker' => 0]] as $arguments) {
            try {
                new WorkerPool(new LoopDriver(), ...$arguments);
                self::fail((string) array_key_first($arguments));
            } catch (InvalidConfigurationException $e) {
                self::assertSame(3002, $e->getCode());
            }
        }
    }

    #[Test]
    public function aTaskGoesToTheLeastLoadedWorker(): void
    {
        $loop = new LoopDriver();
        $pool = new WorkerPool($loop, workerCount: 2, maxFibersPerWorker: 1);

        $pool->submit(static fn(): string => 'a'); // worker-0
        $pool->submit(static fn(): string => 'b'); // worker-1, as worker-0 has a fiber in flight
        self::assertSame(0, $pool->backlogSize, 'each worker took one');

        $pool->submit(static fn(): string => 'c');
        self::assertSame(1, $pool->backlogSize, 'both busy: the third waits');
        $loop->run();

        self::assertSame([3, 0], [$pool->totalCompleted, $pool->backlogSize]);
    }

    #[Test]
    public function defaultsAreFourWorkersOfSixteenFibers(): void
    {
        $loop = new LoopDriver();
        self::assertSame(4, (new WorkerPool($loop))->workerCount);

        $pool = new WorkerPool($loop, workerCount: 1);
        for ($i = 0; $i < 16; ++$i) {
            $pool->submit(static fn(): int => $i);
        }
        self::assertSame(0, $pool->backlogSize, 'sixteen fibers in flight');
        $pool->submit(static fn(): string => 'seventeenth');
        self::assertSame(1, $pool->backlogSize);
        $loop->run();

        self::assertSame(17, $pool->totalCompleted);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aSubmissionRefusedAfterShutdownIsNotCounted(): void
    {
        $pool = new WorkerPool(new LoopDriver());
        $pool->shutdown();

        try {
            $pool->submit(static fn(): null => null);
            self::fail('refused');
        } catch (WorkerMisuseException $e) {
            self::assertSame(3032, $e->getCode());
        }

        self::assertSame(0, $pool->totalSubmitted);
    }

    #[Test]
    public function aFailedTaskAlsoLetsTheBacklogIn(): void
    {
        $loop = new LoopDriver();
        $pool = new WorkerPool($loop, workerCount: 1, maxFibersPerWorker: 1);

        $pool->submit(static fn(): never => throw new \RuntimeException('failed'))->catch(static fn(): null => null);
        $waiting = $pool->submit(static fn(): string => 'ran after the failure');
        self::assertSame(1, $pool->backlogSize);
        $loop->run();

        self::assertSame('ran after the failure', $waiting->wait());
        self::assertSame([1, 1], [$pool->totalCompleted, $pool->totalFailed]);
    }

    #[Test]
    public function theLatencyIsTheTaskDurationInMilliseconds(): void
    {
        $loop = new LoopDriver();
        $metrics = new InMemoryMetricsCollector();
        $pool = new WorkerPool($loop, workerCount: 1, metrics: $metrics);

        $pool->submit(static fn() => usleep(20_000));
        $loop->run();

        $latency = $metrics->tracker('async.worker.task')?->average() ?? 0.0;
        self::assertGreaterThanOrEqual(15.0, $latency);
        self::assertLessThan(1_000.0, $latency);
    }

    /** The limit holds for the operation of a promise, and the tasks that wait start when it settles. */
    #[Test]
    public function aPoolCanHoldASlotUntilThePromiseOfItsTaskSettles(): void
    {
        $running = ['until the function returns' => 3, 'until the promise settles' => 1];

        foreach (array_keys($running) as $index => $name) {
            $loop = new LoopDriver();
            $pool = WorkerPool::within(new PoolLimits(workerCount: 1, maxFibersPerWorker: 1, holdUntilSettled: $index === 1), $loop);
            [$open, $most] = [0, 0];

            for ($task = 0; $task < 3; ++$task) {
                $pool->submit(static function () use ($loop, &$open, &$most): PromiseContract {
                    $most = max($most, ++$open);

                    return Promise::delay(0.002, $loop)->finally(static function () use (&$open): void {
                        --$open;
                    });
                });
                $loop->delay(0.0005 * $task, static fn(): int => $pool->totalSubmitted);
            }

            $pool->submit(static fn(): null => null);
            $loop->run();

            self::assertLessThanOrEqual($running[$name], $most, $name);
            self::assertSame([4, 0], [$pool->totalCompleted, $pool->backlogSize], $name);
        }

        self::assertSame(1, $most);
    }

    /** @return iterable<string, array{int|null, int}> the limit, and how many of five tasks are taken by a pool of two slots */
    public static function backlogLimits(): iterable
    {
        yield 'no limit' => [null, 5];
        yield 'two tasks wait' => [2, 4];
        yield 'none waits' => [0, 2];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('backlogLimits')]
    public function aFullBacklogRefusesOneMoreTaskWhateverItsPriority(?int $limit, int $taken): void
    {
        $loop = new LoopDriver();
        $pool = WorkerPool::within(new PoolLimits(workerCount: 2, maxFibersPerWorker: 1, maxBacklog: $limit), $loop);

        for ($task = 0; $task < 5; ++$task) {
            try {
                $pool->submit(static fn(): null => null, TaskPriority::Critical);
            } catch (WorkerCapacityException $full) {
                self::assertSame([3030, $limit], [$full->getCode(), $full->maxBacklog]);
            }
        }

        self::assertSame([$taken, $taken - 2], [$pool->totalSubmitted, $pool->backlogSize]);
        $loop->run();
        self::assertSame($taken, $pool->totalCompleted);

        $pool->submit(static fn(): null => null);
        self::assertSame(0, $pool->backlogSize, 'a free slot takes a task at once');
    }

    /** @return iterable<string, array{\Closure(): PoolLimits, InvalidSettingException}> */
    public static function limitsOutOfRange(): iterable
    {
        yield 'no worker' => [static fn(): PoolLimits => new PoolLimits(workerCount: 0), InvalidSettingException::belowOne('workerCount')];
        yield 'no fiber' => [static fn(): PoolLimits => new PoolLimits(maxFibersPerWorker: 0), InvalidSettingException::belowOne('maxFibersPerWorker')];
        yield 'less than no task' => [static fn(): PoolLimits => new PoolLimits(maxBacklog: -1), InvalidSettingException::belowZero('maxBacklog')];
    }

    /** @param \Closure(): PoolLimits $limits */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('limitsOutOfRange')]
    public function limitsOutOfRangeAreRefused(\Closure $limits, InvalidSettingException $refusal): void
    {
        $this->expectExceptionObject($refusal);

        $limits();
    }

    #[Test]
    public function thePoolOfTheDefaultLimitsIsTheDefaultPool(): void
    {
        $loop = new LoopDriver();

        self::assertEquals(new WorkerPool($loop), WorkerPool::within(new PoolLimits(), $loop));
    }
}
