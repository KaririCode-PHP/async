<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Exception;

use KaririCode\Async\Exception\AggregateException;
use KaririCode\Async\Exception\AsCode;
use KaririCode\Async\Exception\AsyncException;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\ChannelFullException;
use KaririCode\Async\Exception\InvalidCapacityException;
use KaririCode\Async\Exception\InvalidCronExpressionException;
use KaririCode\Async\Exception\InvalidSettingException;
use KaririCode\Async\Exception\NothingToAwaitException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\Async\Exception\ResolvedWithItselfException;
use KaririCode\Async\Exception\WaitWithoutLoopException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-011). A message states the rule and repeats no value it was given
 * (E-047).
 */
#[CoversClass(InvalidSettingException::class)]
#[CoversClass(InvalidCapacityException::class)]
#[CoversClass(InvalidCronExpressionException::class)]
#[CoversClass(ResolvedWithItselfException::class)]
#[CoversClass(WaitWithoutLoopException::class)]
#[CoversClass(NothingToAwaitException::class)]
#[CoversClass(ChannelClosedException::class)]
#[CoversClass(ChannelFullException::class)]
#[CoversClass(NullSentException::class)]
#[CoversClass(OutsideFiberException::class)]
#[CoversClass(WorkerCapacityException::class)]
#[CoversClass(WorkerMisuseException::class)]
#[CoversClass(AggregateException::class)]
#[CoversClass(AsCode::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): AsyncException, AsCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'InvalidSettingException::belowOne' => [static fn(): AsyncException => InvalidSettingException::belowOne(setting: 'maxWorkers'), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: "maxWorkers" must be 1 or more.', ['setting' => 'maxWorkers']];
        yield 'InvalidSettingException::notPositiveSeconds' => [static fn(): AsyncException => InvalidSettingException::notPositiveSeconds(setting: 'maxWorkers'), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: "maxWorkers" must be a finite number of seconds above 0.', ['setting' => 'maxWorkers']];
        yield 'InvalidSettingException::pollInterval' => [static fn(): AsyncException => InvalidSettingException::pollInterval(), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: "pollIntervalSeconds" must be above 0 and at most 60.', ['setting' => 'pollIntervalSeconds']];
        yield 'InvalidSettingException::taskSchedulerBinding' => [static fn(): AsyncException => InvalidSettingException::taskSchedulerBinding(), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: the container binding of TaskScheduler must resolve to a KaririCode\\Async\\Core\\Scheduler\\TaskScheduler.', ['setting' => 'TaskScheduler binding']];
        yield 'InvalidSettingException::eventLoopBinding' => [static fn(): AsyncException => InvalidSettingException::eventLoopBinding(), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: the container binding of EventLoop must resolve to a KaririCode\\EventLoop\\Contract\\EventLoop.', ['setting' => 'EventLoop binding']];
        yield 'InvalidSettingException::belowZero' => [static fn(): AsyncException => InvalidSettingException::belowZero(setting: 'maxBacklog'), AsCode::InvalidConfiguration, Configuration::class, '[AS_3002] Invalid async configuration: "maxBacklog" must be 0 or more.', ['setting' => 'maxBacklog']];
        yield 'InvalidCapacityException::belowOne' => [static fn(): AsyncException => InvalidCapacityException::belowOne(capacity: 0), AsCode::InvalidCapacity, Configuration::class, '[AS_3024] A buffered channel holds at least 1 value.', ['capacity' => 0]];
        yield 'InvalidCronExpressionException::fieldCount' => [static fn(): AsyncException => InvalidCronExpressionException::fieldCount(expression: "* * *\n"), AsCode::InvalidCronExpression, Configuration::class, '[AS_3040] The cron expression "* * *\\n" needs five fields: minute, hour, day of month, month, day of week.', ['expression' => "* * *\n"]];
        yield 'InvalidCronExpressionException::fieldSyntax' => [static fn(): AsyncException => InvalidCronExpressionException::fieldSyntax(expression: "* * *\n", field: 'minute'), AsCode::InvalidCronExpression, Configuration::class, '[AS_3040] The minute field of the cron expression "* * *\\n" takes *, numbers, ranges a-b, steps /n and commas.', ['expression' => "* * *\n", 'field' => 'minute']];
        yield 'InvalidCronExpressionException::fieldRange' => [static fn(): AsyncException => InvalidCronExpressionException::fieldRange(expression: "* * *\n", field: 'minute', min: 0, max: 59), AsCode::InvalidCronExpression, Configuration::class, '[AS_3040] The minute field of the cron expression "* * *\\n" allows 0–59, ranges that go up and steps of 1 or more.', ['expression' => "* * *\n", 'field' => 'minute']];
        yield 'ResolvedWithItselfException::sameObject' => [static fn(): AsyncException => ResolvedWithItselfException::sameObject(), AsCode::ResolvedWithItself, Configuration::class, '[AS_3012] A promise cannot be resolved with itself.', []];
        yield 'WaitWithoutLoopException::pending' => [static fn(): AsyncException => WaitWithoutLoopException::pending(), AsCode::WaitWithoutLoop, Configuration::class, '[AS_3015] A pending promise without an event loop cannot be waited for: nothing could settle it.', []];
        yield 'NothingToAwaitException::forAny' => [static fn(): AsyncException => NothingToAwaitException::forAny(), AsCode::NothingToAwait, Configuration::class, '[AS_3016] PromiseAggregator::any() needs at least one promise.', []];
        yield 'ChannelClosedException::onSend' => [static fn(): AsyncException => ChannelClosedException::onSend(), AsCode::ChannelClosed, Configuration::class, '[AS_3020] The channel is closed: no value can be sent on it.', []];
        yield 'ChannelClosedException::whileSending' => [static fn(): AsyncException => ChannelClosedException::whileSending(), AsCode::ChannelClosed, Configuration::class, '[AS_3020] The channel closed while the send waited: the value was not taken.', []];
        yield 'ChannelClosedException::onSubscribe' => [static fn(): AsyncException => ChannelClosedException::onSubscribe(), AsCode::ChannelClosed, Configuration::class, '[AS_3020] The broadcast channel is closed: it takes no new subscriber.', []];
        yield 'ChannelFullException::withoutFiber' => [static fn(): AsyncException => ChannelFullException::withoutFiber(capacity: 0), AsCode::ChannelFull, Configuration::class, '[AS_3021] The channel buffer is full (0 values) and waiting for room needs a fiber; use trySend() outside one.', ['capacity' => 0]];
        yield 'NullSentException::reservedForClose' => [static fn(): AsyncException => NullSentException::reservedForClose(), AsCode::NullSent, Configuration::class, '[AS_3022] Null cannot be sent: it is the close signal that receive() returns.', []];
        yield 'OutsideFiberException::wouldWait' => [static fn(): AsyncException => OutsideFiberException::wouldWait(operation: 'UnbufferedChannel::send()'), AsCode::OutsideFiber, Configuration::class, '[AS_3023] "UnbufferedChannel::send()" would wait, and waiting needs a fiber: call it from one (a FiberWorker task has one) or use the try variant.', ['operation' => 'UnbufferedChannel::send()']];
        yield 'WorkerCapacityException::atCapacity' => [static fn(): AsyncException => WorkerCapacityException::atCapacity(maxConcurrentFibers: 16), AsCode::WorkerAtCapacity, Runtime::class, '[AS_3030] The worker already runs its maximum of 16 fiber(s).', ['maxConcurrentFibers' => 16]];
        yield 'WorkerCapacityException::backlogFull' => [static fn(): AsyncException => WorkerCapacityException::backlogFull(maxBacklog: 100), AsCode::WorkerAtCapacity, Runtime::class, '[AS_3030] Every worker of the pool is full, and the backlog already holds its maximum of 100 task(s).', ['maxBacklog' => 100, 'maxConcurrentFibers' => 0]];
        yield 'WorkerMisuseException::stopped' => [static fn(): AsyncException => WorkerMisuseException::stopped(), AsCode::WorkerStopped, Configuration::class, '[AS_3032] The worker was stopped and accepts no task.', []];
    }

    /**
     * @param \Closure(): AsyncException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, AsCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }

    #[Test]
    public function anAggregateCarriesEveryReasonAndChainsTheFirst(): void
    {
        $first = new \RuntimeException('primary down');
        $second = new \LogicException('replica down');

        $e = AggregateException::allRejected([$first, $second]);

        self::assertInstanceOf(Runtime::class, $e);
        self::assertInstanceOf(AsyncException::class, $e);
        self::assertSame(AsCode::AllRejected, $e->errorCode);
        self::assertSame([$first, $second], $e->reasons);
        self::assertSame($first, $e->getPrevious());
        self::assertSame('[AS_3014] All 2 promise(s) were rejected; the reasons are in $reasons, the first is chained.', $e->getMessage());
    }

    #[Test]
    public function everyCodeIsThrownByANamedConstructor(): void
    {
        $thrown = array_map(static fn(array $row): int => $row[1]->value, iterator_to_array(self::constructors(), false));
        $thrown[] = AsCode::AllRejected->value;
        $thrown = array_values(array_unique($thrown));
        sort($thrown);
        $codes = array_map(static fn(AsCode $code): int => $code->value, AsCode::cases());
        sort($codes);

        self::assertSame($codes, $thrown);
    }

    #[Test]
    public function theCodeTableNamesItsPrefixAndBlock(): void
    {
        self::assertSame('AS', AsCode::prefix());
        self::assertSame([3000, 3049], [AsCode::block()->first, AsCode::block()->last]);
    }
}
