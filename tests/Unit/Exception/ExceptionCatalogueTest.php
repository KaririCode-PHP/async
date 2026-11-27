<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Exception;

use KaririCode\Async\Exception\AggregateException;
use KaririCode\Async\Exception\AsCode;
use KaririCode\Async\Exception\ChannelMisuseException;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\PromiseMisuseException;
use KaririCode\Async\Exception\WorkerCapacityException;
use KaririCode\Async\Exception\WorkerMisuseException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every named constructor: its code, its family and its exact message (E-047: input is quoted). */
#[CoversClass(AsCode::class)]
#[CoversClass(AggregateException::class)]
#[CoversClass(ChannelMisuseException::class)]
#[CoversClass(InvalidConfigurationException::class)]
#[CoversClass(PromiseMisuseException::class)]
#[CoversClass(WorkerCapacityException::class)]
#[CoversClass(WorkerMisuseException::class)]
final class ExceptionCatalogueTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): \Throwable, AsCode, class-string, string}> */
    public static function catalogue(): iterable
    {
        yield 'invalid value' => [static fn() => InvalidConfigurationException::invalidValue('maxWorkers', 'must be 1 or more'), AsCode::InvalidConfiguration, Configuration::class, 'Invalid async configuration: "maxWorkers" must be 1 or more.'];
        yield 'invalid capacity' => [static fn() => InvalidConfigurationException::invalidCapacity(0), AsCode::InvalidCapacity, Configuration::class, 'A buffered channel holds at least 1 value; capacity 0 given.'];
        yield 'invalid cron, input quoted' => [static fn() => InvalidConfigurationException::invalidCronExpression("* * *\n", 'it needs five fields'), AsCode::InvalidCronExpression, Configuration::class, 'Invalid cron expression "* * *\\n": it needs five fields.'];
        yield 'resolved with itself' => [static fn() => PromiseMisuseException::resolvedWithItself(), AsCode::ResolvedWithItself, Configuration::class, 'A promise cannot be resolved with itself.'];
        yield 'wait without loop' => [static fn() => PromiseMisuseException::waitWithoutLoop(), AsCode::WaitWithoutLoop, Configuration::class, 'A pending promise without an event loop cannot be waited for: nothing could settle it.'];
        yield 'nothing to await' => [static fn() => PromiseMisuseException::nothingToAwait('PromiseAggregator::any()'), AsCode::NothingToAwait, Configuration::class, '"PromiseAggregator::any()" needs at least one promise.'];
        yield 'channel closed' => [static fn() => ChannelMisuseException::closed(), AsCode::ChannelClosed, Configuration::class, 'The channel is closed: no value can be sent on it.'];
        yield 'channel full' => [static fn() => ChannelMisuseException::full(8), AsCode::ChannelFull, Configuration::class, 'The channel buffer is full (8 values) and waiting for room needs a fiber; use trySend() outside one.'];
        yield 'null sent' => [static fn() => ChannelMisuseException::nullSent(), AsCode::NullSent, Configuration::class, 'Null cannot be sent: it is the close signal that receive() returns.'];
        yield 'outside a fiber' => [static fn() => ChannelMisuseException::outsideFiber('UnbufferedChannel::send()'), AsCode::OutsideFiber, Configuration::class, '"UnbufferedChannel::send()" would wait, and waiting needs a fiber: call it from one (a FiberWorker task has one) or use the try variant.'];
        yield 'worker at capacity' => [static fn() => WorkerCapacityException::atCapacity(16), AsCode::WorkerAtCapacity, Runtime::class, 'The worker already runs its maximum of 16 fiber(s).'];
        yield 'worker stopped' => [static fn() => WorkerMisuseException::stopped(), AsCode::WorkerStopped, Configuration::class, 'The worker was stopped and accepts no task.'];
    }

    /**
     * @param \Closure(): \Throwable $build
     * @param class-string           $family
     */
    #[DataProvider('catalogue')]
    public function testCodeFamilyAndMessage(\Closure $build, AsCode $code, string $family, string $message): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame('[AS_' . $code->value . '] ' . $message, $exception->getMessage());
    }

    public function testAnAggregateCarriesEveryReasonAndChainsTheFirst(): void
    {
        $first = new \RuntimeException('primary down');
        $second = new \LogicException('replica down');

        $e = AggregateException::allRejected([$first, $second]);

        self::assertInstanceOf(Runtime::class, $e);
        self::assertSame(AsCode::AllRejected, $e->errorCode);
        self::assertSame([$first, $second], $e->reasons);
        self::assertSame($first, $e->getPrevious());
        self::assertSame('[AS_3014] All 2 promise(s) were rejected; the reasons are in $reasons, the first is chained.', $e->getMessage());
    }

    public function testTheCodeTableNamesItsPrefixAndBlock(): void
    {
        self::assertSame('AS', AsCode::prefix());
        self::assertSame([3000, 3049], [AsCode::block()->first, AsCode::block()->last]);
    }
}
