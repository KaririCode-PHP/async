<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Integration;

use KaririCode\Async\Contract\Promise as PromiseContract;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Integration\ArfaAsyncProcessor;
use KaririCode\Async\Integration\CacheIntegration;
use KaririCode\Async\Integration\EventDispatchBridge;
use KaririCode\Async\Tests\Fixture\ArrayCache;
use KaririCode\Async\Tests\Fixture\ForeignPromise;
use KaririCode\Async\Tests\Fixture\RecordingDispatcher;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

#[CoversClass(CacheIntegration::class)]
#[CoversClass(EventDispatchBridge::class)]
#[CoversClass(ArfaAsyncProcessor::class)]
final class IntegrationsTest extends TestCase
{
    #[Test]
    public function cacheCallsRunOnALaterTickAndSettleWithTheirResults(): void
    {
        $loop = new LoopDriver();
        $cache = new ArrayCache();
        $async = new CacheIntegration($cache, $loop);

        $stored = $async->storeAsync('rate', 4.2, 60);
        $read = $async->getAsync('rate');
        $missing = $async->getAsync('nothing', 'default');
        self::assertSame([], $cache->calls, 'nothing runs before the loop');

        $loop->run();

        self::assertTrue($stored->wait());
        self::assertSame(4.2, $read->wait());
        self::assertSame('default', $missing->wait());
        self::assertTrue($async->deleteAsync('rate')->wait());
        self::assertSame(['set rate ttl=60', 'get rate', 'get nothing', 'delete rate'], $cache->calls);
    }

    #[Test]
    public function rememberComputesOnlyOnAMissAndStoresTheValue(): void
    {
        $loop = new LoopDriver();
        $cache = new ArrayCache();
        $async = new CacheIntegration($cache, $loop);
        $computed = 0;
        $compute = static function () use (&$computed): string {
            ++$computed;

            return 'fresh';
        };

        $first = $async->remember('k', $compute, 30);
        $loop->run();
        $second = $async->remember('k', $compute, 30);
        $loop->run();

        self::assertSame(['fresh', 'fresh'], [$first->wait(), $second->wait()]);
        self::assertSame(1, $computed);
        self::assertSame(['get k', 'set k ttl=30', 'get k'], $cache->calls);
    }

    #[Test]
    public function rememberStoresWhatAPromiseFulfilsWith(): void
    {
        $loop = new LoopDriver();
        $cache = new ArrayCache();
        $async = new CacheIntegration($cache, $loop);

        $own = $async->remember('own', static fn() => Promise::defer(static fn(): string => 'computed', $loop), 30);
        $loop->run();
        $foreign = $async->remember('foreign', static fn() => new ForeignPromise($loop, 'computed elsewhere'), 30);
        $loop->run();

        self::assertSame(['own' => 'computed', 'foreign' => 'computed elsewhere'], $cache->values);
        self::assertSame(['computed', 'computed elsewhere'], [$own->wait(), $foreign->wait()]);
    }

    #[Test]
    public function rememberStoresNothingWhenThePromiseRejects(): void
    {
        $loop = new LoopDriver();
        $cache = new ArrayCache();
        $remembered = (new CacheIntegration($cache, $loop))->remember('k', static fn() => Promise::rejected(new \RuntimeException('not computed'), $loop));
        $loop->run();

        self::assertSame([], $cache->values);
        $this->expectExceptionMessage('not computed');
        $remembered->wait();
    }

    #[Test]
    public function aCacheFailureRejectsThePromise(): void
    {
        $loop = new LoopDriver();
        $cache = new ArrayCache();
        $cache->failure = new \RuntimeException('cache down');
        $async = new CacheIntegration($cache, $loop);
        $outcomes = [];

        foreach ([$async->getAsync('a'), $async->storeAsync('a', 1), $async->deleteAsync('a'), $async->remember('a', static fn(): int => 1)] as $promise) {
            $promise->catch(static function (\Throwable $e) use (&$outcomes): void {
                $outcomes[] = $e->getMessage();
            });
        }
        $loop->run();

        self::assertSame(['cache down', 'cache down', 'cache down', 'cache down'], $outcomes);
    }

    #[Test]
    public function anEventIsDispatchedOnALaterTick(): void
    {
        $loop = new LoopDriver();
        $dispatcher = new RecordingDispatcher();
        $event = new \stdClass();

        $promise = (new EventDispatchBridge($dispatcher, $loop))->dispatchAsync($event);
        self::assertSame([], $dispatcher->dispatched);
        $loop->run();

        self::assertSame($event, $promise->wait());
        self::assertSame([$event], $dispatcher->dispatched);
    }

    #[Test]
    public function aFailingListenerRejectsTheDispatch(): void
    {
        $loop = new LoopDriver();
        $dispatcher = new RecordingDispatcher();
        $dispatcher->failure = new \LogicException('listener failed');
        $promise = (new EventDispatchBridge($dispatcher, $loop))->dispatchAsync(new \stdClass());
        $loop->run();

        $this->expectExceptionMessage('listener failed');
        $promise->wait();
    }

    #[Test]
    public function sequentialStepsPassTheirOutputOnAndAFailureSkipsTheRest(): void
    {
        $loop = new LoopDriver();
        $processor = new ArfaAsyncProcessor($loop);
        $ran = [];

        $doubled = $processor->executeSequential(3, [
            static fn(int $value): int => $value + 1,
            static fn(int $value): int => $value * 2,
        ]);
        $failed = $processor->executeSequential(1, [
            static fn(): never => throw new \RuntimeException('step 1'),
            static function () use (&$ran): void {
                $ran[] = 'step 2';
            },
        ]);
        $loop->run();

        self::assertSame(8, $doubled->wait());
        self::assertSame([], $ran, 'the step after a failure does not run');
        $this->expectExceptionMessage('step 1');
        $failed->wait();
    }

    #[Test]
    public function parallelStepsShareTheInputAndKeepTheirOrder(): void
    {
        $loop = new LoopDriver();
        $processor = new ArfaAsyncProcessor($loop);

        $results = $processor->executeParallel(10, [
            static fn(int $value): int => $value + 1,
            static fn(int $value): int => $value * 3,
        ]);
        $wrapped = $processor->wrapStep(static fn(): string => 'wrapped');
        $wrappedFailure = $processor->wrapStep(static fn(): never => throw new \RuntimeException('wrapped failure'));
        $parallelFailure = $processor->executeParallel(0, [static fn(): never => throw new \RuntimeException('parallel failure')]);
        $loop->run();

        self::assertSame([11, 30], $results->wait());
        self::assertSame('wrapped', $wrapped->wait());

        foreach (['wrapped failure' => $wrappedFailure, 'parallel failure' => $parallelFailure] as $message => $promise) {
            try {
                $promise->wait();
                self::fail($message);
            } catch (\RuntimeException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
    }

    /** Two requests miss the same key at once: one computes, and both get its outcome. */
    #[Test]
    public function aMissingKeyIsComputedOnceWhileItsPromiseIsPending(): void
    {
        $loop = new LoopDriver();
        $async = new CacheIntegration(new ArrayCache(), $loop);
        $computed = [];
        $compute = static function (string $name, ?\Throwable $failure = null) use ($loop, &$computed): \Closure {
            return static function () use ($name, $failure, $loop, &$computed): PromiseContract {
                $computed[] = $name;

                return Promise::delay(0.002, $loop)->then(static fn(): string => $failure === null ? $name : throw $failure);
            };
        };

        $first = $async->remember('k', $compute('first'));
        $second = $async->remember('k', $compute('second'));
        $other = $async->remember('another', $compute('other'));
        $failure = new \RuntimeException('not computed');
        $lost = [$async->remember('lost', $compute('lost', $failure)), $async->remember('lost', $compute('lost too'))];
        $loop->run();

        self::assertSame(['first', 'first', 'other'], [$first->wait(), $second->wait(), $other->wait()]);

        foreach ($lost as $promise) {
            try {
                $promise->wait();
                self::fail('both wait for the same failure');
            } catch (\RuntimeException $thrown) {
                self::assertSame($failure, $thrown);
            }
        }

        self::assertSame('again', $async->remember('lost', $compute('again'))->wait(), 'a failure is not kept');
        self::assertSame(['first', 'other', 'lost', 'again'], $computed);
    }

    /** The cache refuses the value: the call fails, and the next one computes again. */
    #[Test]
    public function aValueThatTheCacheDoesNotTakeIsComputedAgain(): void
    {
        $loop = new LoopDriver();
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('set')->willThrowException(new \RuntimeException('read only'));
        $async = new CacheIntegration($cache, $loop);
        $computed = [];
        $compute = static function () use (&$computed): string {
            $computed[] = 'computed';

            return 'value';
        };

        for ($call = 1; $call <= 2; ++$call) {
            try {
                $async->remember('k', $compute)->wait();
                self::fail('the failure of the cache reaches the caller');
            } catch (\RuntimeException $refused) {
                self::assertSame('read only', $refused->getMessage());
                self::assertCount($call, $computed);
            }
        }
    }
}
