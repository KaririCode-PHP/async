<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\CronExpression;
use KaririCode\Async\Core\Scheduler\CronScheduler;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidCronExpressionException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Tests\Fixture\ManualClock;
use KaririCode\EventLoop\Contract\EventLoop;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

#[CoversClass(CronScheduler::class)]
#[CoversClass(CronExpression::class)]
#[CoversClass(InvalidSettingException::class)]
#[CoversClass(InvalidCronExpressionException::class)]
final class CronSchedulerTest extends TestCase
{
    #[Test]
    public function registeringReturnsADescriptorAndAnInvalidExpressionIsRefused(): void
    {
        $cron = new CronScheduler(new LoopDriver());

        self::assertSame('cron-1', $cron->register('*/5 * * * *', static fn(): null => null)->id);
        self::assertSame('cron-2', $cron->register('0 * * * *', static fn(): null => null)->id);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3040);
        $cron->register('61 * * * *', static fn(): null => null);
    }

    #[Test]
    public function aTaskRunsOnceInAMatchingMinuteAndNotInOthers(): void
    {
        $clock = new ManualClock('2026-11-27 12:29:58+00:00');
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.005, clock: $clock);
        $runs = [];
        $cron->register('30 12 * * *', static function () use (&$runs, $clock): void {
            $runs[] = $clock->now()->format('H:i:s');
        });

        $cron->start();
        $loop->delay(0.03, static fn() => $clock->advance(2.0)); // 12:30:00
        $loop->delay(0.06, static fn() => $clock->advance(30.0)); // 12:30:30, the same minute
        $loop->delay(0.09, static fn() => $clock->advance(60.0)); // 12:31:30
        $loop->delay(0.12, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(['12:30:00'], $runs);
    }

    #[Test]
    public function theSameMinuteOnTheNextDayRunsAgain(): void
    {
        $clock = new ManualClock('2026-11-27 12:30:00+00:00');
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.005, clock: $clock);
        $runs = 0;
        $cron->register('30 12 * * *', static function () use (&$runs): void {
            ++$runs;
        });

        $cron->start();
        $loop->delay(0.03, static fn() => $clock->advance(86_400.0));
        $loop->delay(0.06, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(2, $runs, 'deduplicated by minute since the epoch, not by minute of the day');
    }

    #[Test]
    public function expressionsAreReadInUtc(): void
    {
        $clock = new ManualClock('2026-11-27 09:30:00-03:00'); // 12:30 UTC
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.005, clock: $clock);
        $runs = [];
        $cron->register('30 12 * * *', static function () use (&$runs): void {
            $runs[] = 'utc';
        });
        $cron->register('30 9 * * *', static function () use (&$runs): void {
            $runs[] = 'local';
        });

        $cron->start();
        $loop->delay(0.03, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(['utc'], $runs);
    }

    #[Test]
    public function anUnregisteredTaskNoLongerRuns(): void
    {
        $clock = new ManualClock('2026-11-27 12:30:00+00:00');
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.005, clock: $clock);
        $runs = [];
        $kept = static function () use (&$runs): void {
            $runs[] = 'kept';
        };
        $dropped = $cron->register('* * * * *', static function () use (&$runs): void {
            $runs[] = 'dropped';
        });
        $cron->register('* * * * *', $kept);
        $cron->unregister($dropped);

        $cron->start();
        $loop->delay(0.03, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(['kept'], $runs);
    }

    #[Test]
    public function startTwiceRegistersOneTimerAndStopEndsIt(): void
    {
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop);

        $cron->start();
        $cron->start();
        self::assertSame(1, $loop->activeTimerCount);

        $cron->stop();
        $cron->stop();
        self::assertSame(0, $loop->activeTimerCount);
    }

    /** @return iterable<string, array{float}> */
    public static function invalidPollIntervals(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1.0];
        yield 'more than a minute: minutes would be skipped' => [61.0];
        yield 'NAN' => [\NAN];
    }

    #[DataProvider('invalidPollIntervals')]
    #[Group('fail-closed')]
    #[Test]
    public function thePollIntervalIsAboveZeroAndAtMostAMinute(float $seconds): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(3002);

        new CronScheduler(new LoopDriver(), pollIntervalSeconds: $seconds);
    }

    #[Test]
    public function aPollIntervalOfExactlyAMinuteIsAccepted(): void
    {
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 60.0);
        $cron->start();
        $cron->stop();
        $loop->run();

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function timersThatAreLateDoNotAddUpToASkippedMinute(): void
    {
        $clock = new ManualClock('2026-11-27 00:00:59+00:00');
        $timer = static fn(): null => null;
        $due = 0.0;
        $loop = $this->createStub(EventLoop::class);

        foreach (['delay', 'repeat'] as $method) {
            $loop->method($method)->willReturnCallback(static function (float $seconds, callable $callback) use (&$timer, &$due): string {
                [$due, $timer] = [$seconds, $callback(...)];

                return 'timer';
            });
        }

        $loop->method('defer')->willReturnCallback(static function (callable $callback): string {
            $callback();

            return 'deferred';
        });
        $cron = new CronScheduler($loop, pollIntervalSeconds: 60.0, clock: $clock);
        $minutes = [];
        $cron->register('* * * * *', static function () use (&$minutes, $clock): void {
            $minutes[] = $clock->now()->format('H:i');
        });
        $cron->start();

        for ($poll = 0; $poll < 25; ++$poll) {
            $clock->advance($due + 0.05); // each timer fires 50 ms late
            $timer();
        }

        self::assertSame(array_map(static fn(int $minute): string => \sprintf('00:%02d', $minute), range(1, 25)), $minutes);
    }

    #[Test]
    public function aPollThatFailsDoesNotEndTheSchedule(): void
    {
        $clock = new class implements ClockInterface {
            public int $readings = 0;

            public function now(): \DateTimeImmutable
            {
                return ++$this->readings === 3 ? throw new \RuntimeException('no time') : new \DateTimeImmutable('2026-11-27 12:30:00+00:00');
            }
        };
        $loop = new LoopDriver();
        $reported = [];
        $loop->handleErrorsWith(static function (\Throwable $error) use (&$reported): void {
            $reported[] = $error->getMessage();
        });
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.001, clock: $clock);
        $cron->register('31 12 * * *', static fn(): null => null);

        $cron->start();
        $loop->delay(0.05, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(['no time'], $reported);
        self::assertGreaterThan(3, $clock->readings, 'the polls went on');
    }

    #[Test]
    public function consecutiveMinutesEachRun(): void
    {
        // 2026-11-28 00:43 UTC is 1_795_826_580 s, a multiple of 61: one 61-second bucket would hold both minutes
        $clock = new ManualClock('2026-11-28 00:43:00+00:00');
        $loop = new LoopDriver();
        $cron = new CronScheduler($loop, pollIntervalSeconds: 0.005, clock: $clock);
        $runs = [];
        $cron->register('* * * * *', static function () use (&$runs, $clock): void {
            $runs[] = $clock->now()->format('H:i');
        });

        $cron->start();
        $loop->delay(0.03, static fn() => $clock->advance(60.0));
        $loop->delay(0.06, static fn() => $cron->stop());
        $loop->run();

        self::assertSame(['00:43', '00:44'], $runs);
    }

    /** @return iterable<string, array{string, int, list<string>}> the expression, the step back in minutes, and the minutes that ran */
    public static function stepsBack(): iterable
    {
        yield 'a fixed time, a moment' => ['30 12 * * *', 1, ['12:30']];
        yield 'a fixed time, under three hours' => ['30 12 * * *', 179, ['12:30']];
        yield 'a fixed time, three hours' => ['30 12 * * *', 180, ['12:30', '12:30']];
        yield 'a fixed time that did not come before the step' => ['29 12 * * *', 1, ['12:29']];
        yield 'every minute, a moment' => ['* 12 * * *', 4, ['12:30', '12:31']];
        yield 'every minute, more than a moment' => ['* 12 * * *', 5, ['12:30', '12:25', '12:26', '12:27', '12:28', '12:29', '12:30', '12:31']];
        yield 'every hour, more than a moment' => ['30 * * * *', 60, ['12:30', '11:30', '12:30']];
    }

    /**
     * The scheduler starts at 12:30, and then the clock is set back.
     *
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('stepsBack')]
    public function aMinuteThatComesAgainRunsAsCronDoesIt(string $expression, int $back, array $expected): void
    {
        $clock = new ManualClock('2026-11-27 12:30:01+00:00');
        $timer = static fn(): null => null;
        $loop = $this->createMock(EventLoop::class);
        $loop->method('delay')->willReturnCallback(static function (float $seconds, callable $callback) use (&$timer): string {
            $timer = $callback(...);

            return 'timer';
        });
        $loop->method('defer')->willReturnCallback(static function (callable $callback): string {
            $callback();

            return 'deferred';
        });
        $cron = new CronScheduler($loop, clock: $clock);
        $runs = [];
        $cron->register($expression, static function () use (&$runs, $clock): void {
            $runs[] = $clock->now()->format('H:i');
        });
        $cron->start();
        $timer();
        $clock->advance(-60.0 * $back);

        for ($minute = 0; $minute <= $back + 1; ++$minute) {
            $timer();
            $timer(); // a second poll in the same minute
            $clock->advance(60.0);
        }

        self::assertSame($expected, $runs);
    }

    #[Test]
    public function anExpressionRepeatsWithAStarInTheMinuteOrTheHour(): void
    {
        $repeats = array_map(static fn(string $expression): bool => (new CronExpression($expression))->repeats, ['* 3 * * *', '*/5 3 * * *', '0 * * * *', '0,15-45/5 3 * * *', '0 3 * * *']);

        self::assertSame([true, true, true, false, false], $repeats);
    }
}
