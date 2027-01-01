<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Channel\UnbufferedChannel;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\Worker\FiberWorker;
use KaririCode\Async\Enum\WorkerStatus;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FiberWorker::class)]
#[CoversClass(UnbufferedChannel::class)]
#[CoversClass(OutsideFiberException::class)]
#[CoversClass(WorkerCapacityException::class)]
final class FiberWorkerTest extends TestCase
{
    #[Test]
    public function eachTaskRunsInsideAFiber(): void
    {
        $loop = new LoopDriver();
        $where = null;

        (new FiberWorker('w', $loop))
            ->submit(static fn(): bool => \Fiber::getCurrent() !== null)
            ->then(static function (bool $inFiber) use (&$where): void {
                $where = $inFiber;
            });
        $loop->run();

        self::assertTrue($where);
    }

    #[Test]
    public function tasksCommunicateThroughAnUnbufferedChannel(): void
    {
        $loop = new LoopDriver();
        $worker = new FiberWorker('w', $loop);
        $channel = new UnbufferedChannel($loop);
        $received = null;

        $worker->submit(static function () use ($channel): void {
            foreach ([1, 2, 3] as $value) {
                $channel->send($value);
            }

            $channel->close();
        });
        $worker->submit(static function () use ($channel): array {
            $values = [];

            while (($value = $channel->receive()) !== null) {
                $values[] = $value;
            }

            return $values;
        })->then(static function (array $values) use (&$received): void {
            $received = $values;
        });

        $loop->run();

        self::assertSame([1, 2, 3], $received);
        self::assertSame(0, $worker->activeFibers);
        self::assertSame(WorkerStatus::Idle, $worker->status);
    }

    #[Test]
    public function taskCanAwaitAnEventLoopSuspension(): void
    {
        $loop = new LoopDriver();
        $result = null;

        (new FiberWorker('w', $loop))->submit(static function () use ($loop): string {
            $suspension = $loop->createSuspension();
            $loop->delay(0.01, static fn() => $suspension->resume('io-ready'));

            $value = $suspension->suspend();
            self::assertIsString($value);

            return $value;
        })->then(static function (string $value) use (&$result): void {
            $result = $value;
        });
        $loop->run();

        self::assertSame('io-ready', $result);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aBurstOfSubmissionsIsCappedBeforeTheLoopRuns(): void
    {
        $worker = new FiberWorker('w', new LoopDriver(), maxConcurrentFibers: 2);
        $worker->submit(static fn(): int => 1);
        $worker->submit(static fn(): int => 2);

        $this->expectException(WorkerCapacityException::class);
        $worker->submit(static fn(): int => 3);
    }

    #[Test]
    public function aFailingTaskRejectsAndReleasesItsSlot(): void
    {
        $loop = new LoopDriver();
        $worker = new FiberWorker('w', $loop, maxConcurrentFibers: 1);
        $error = null;

        $worker->submit(static fn() => throw new \RuntimeException('boom'))
            ->catch(static function (\Throwable $e) use (&$error): void {
                $error = $e->getMessage();
            });
        $loop->run();

        self::assertSame('boom', $error);
        self::assertSame(0, $worker->activeFibers);
    }

    #[Group('fail-closed')]
    #[Test]
    public function blockingChannelUseOutsideAFiberFailsWithAQueueError(): void
    {
        $this->expectException(ChannelMisuseException::class);
        $this->expectExceptionCode(3023);

        (new UnbufferedChannel(new LoopDriver()))->send('no receiver, no fiber');
    }

    /** @return iterable<string, array{bool, int, int}> the option, the slots in use while the promise is pending, and after it */
    public static function slotsOfAPendingPromise(): iterable
    {
        yield 'until the function returns' => [false, 0, 0];
        yield 'until the promise settles' => [true, 1, 0];
    }

    #[Test]
    #[DataProvider('slotsOfAPendingPromise')]
    public function aTaskThatReturnsAPendingPromiseHoldsItsSlotOnlyWhenAsked(bool $hold, int $during, int $after): void
    {
        $loop = new LoopDriver();
        $worker = new FiberWorker('w', $loop, maxConcurrentFibers: 1, holdUntilSettled: $hold);
        $slots = [];

        foreach ([static fn(): PromiseContract => Promise::delay(0.01, $loop), static fn(): PromiseContract => Promise::rejected(new \RuntimeException('refused'), $loop), static fn(): never => throw new \RuntimeException('thrown')] as $task) {
            $outcome = $worker->submit($task);
            $loop->delay(0.005, static function () use ($worker, &$slots): void {
                $slots[] = $worker->activeFibers;
            });
            $outcome->finally(static function () use ($worker, &$slots): void {
                $slots[] = $worker->activeFibers;
            });
            $loop->run();
        }

        self::assertSame([$during, $after, $after, 0, $after, 0], $slots, 'who hears of the outcome finds the slot free');
        self::assertSame(WorkerStatus::Idle, $worker->status);
    }

    /** PHP destroys a fiber that nothing can resume, and no promise settles then. */
    #[Test]
    public function aFiberThatNothingCanResumeFreesItsSlotAlsoWhenThePromiseWouldHoldIt(): void
    {
        $loop = new LoopDriver();
        $worker = new FiberWorker('w', $loop, holdUntilSettled: true);
        $worker->submit(static fn(): mixed => \Fiber::suspend());
        $loop->run();
        gc_collect_cycles();

        self::assertSame(0, $worker->activeFibers);
    }
}
