<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Integration;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Integration\CircuitBreakerBridge;
use KaririCode\Async\Tests\Fixture\ForeignPromise;
use KaririCode\Async\Tests\Fixture\RecordingCircuitBreaker;
use KaririCode\AsyncPrimitives\Exception\TimeoutException;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CircuitBreakerBridge::class)]
final class CircuitBreakerBridgeTest extends TestCase
{
    #[Test]
    public function aSynchronousResultIsRecordedAsSuccess(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $outcome = $this->settle($loop, $bridge->execute(static fn(): string => 'ok'));

        self::assertSame(['fulfilled', 'ok'], $outcome);
        self::assertSame(['acquired', 'success'], $breaker->events);
    }

    #[Test]
    public function aPromiseThatRejectsLaterIsRecordedAsFailure(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $outcome = $this->settle($loop, $bridge->execute(static function () use ($loop) {
            $deferred = new Deferred($loop);
            $loop->delay(0.01, static fn() => $deferred->reject(new \RuntimeException('upstream down')));

            return $deferred->promise;
        }));

        self::assertSame('rejected', $outcome[0]);
        self::assertSame(['acquired', 'failure: upstream down'], $breaker->events, 'returning a promise is not a success');
    }

    #[Test]
    public function aPromiseThatFulfilsLaterIsRecordedAsSuccess(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $outcome = $this->settle($loop, $bridge->execute(static function () use ($loop) {
            $deferred = new Deferred($loop);
            $loop->delay(0.01, static fn() => $deferred->resolve(42));

            return $deferred->promise;
        }));

        self::assertSame(['fulfilled', 42], $outcome);
        self::assertSame(['acquired', 'success'], $breaker->events);
    }

    #[Test]
    public function theOutcomeOfAPromiseOfAnotherLibraryIsRecordedWhenItSettles(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $rejected = $this->settle($loop, $bridge->execute(static fn() => new ForeignPromise($loop, new \RuntimeException('upstream down'))));
        $fulfilled = $this->settle($loop, $bridge->execute(static fn() => new ForeignPromise($loop, 'ok')));

        self::assertSame(['rejected', ['fulfilled', 'ok']], [$rejected[0], $fulfilled]);
        self::assertSame(['acquired', 'failure: upstream down', 'acquired', 'success'], $breaker->events);
    }

    #[Group('fail-closed')]
    #[Test]
    public function theTimeLimitAppliesToAPromiseOfAnotherLibrary(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $outcome = $this->settle($loop, $bridge->execute(static fn() => new ForeignPromise($loop, 'too late', seconds: 0.05), timeoutSeconds: 0.01));

        self::assertInstanceOf(TimeoutException::class, $outcome[1]);
        self::assertCount(2, $breaker->events);
        self::assertStringStartsWith('failure: ', $breaker->events[1]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRejectedAdmissionCarriesTheBreakersRetryAfterAndSkipsTheOperation(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge(retryAfterSeconds: 30);
        $breaker->open = true;
        $ran = false;

        $outcome = $this->settle($loop, $bridge->execute(static function () use (&$ran): void {
            $ran = true;
        }));

        self::assertFalse($ran);
        self::assertSame('rejected', $outcome[0]);
        self::assertInstanceOf(CallNotPermittedException::class, $outcome[1]);
        self::assertSame(30, $outcome[1]->retryAfterSeconds);
        self::assertSame([], $breaker->events);
        self::assertTrue($bridge->isOpen());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aTimeoutIsRecordedOnceAndTheLateOutcomeIsDropped(): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();

        $outcome = $this->settle($loop, $bridge->execute(static function () use ($loop) {
            $deferred = new Deferred($loop);
            $loop->delay(0.05, static fn() => $deferred->resolve('too late'));

            return $deferred->promise;
        }, timeoutSeconds: 0.01));

        self::assertSame('rejected', $outcome[0]);
        self::assertInstanceOf(TimeoutException::class, $outcome[1]);
        self::assertCount(2, $breaker->events);
        self::assertSame('acquired', $breaker->events[0]);
        self::assertStringStartsWith('failure: ', $breaker->events[1]);
    }

    /** @return iterable<string, array{0: \Closure(LoopDriver): mixed, 1: string, 2?: float}> */
    public static function outcomes(): iterable
    {
        yield 'a value' => [static fn(): string => 'ok', 'fulfilled'];
        yield 'a promise that fulfils' => [static fn(LoopDriver $loop) => Promise::defer(static fn(): string => 'ok', $loop), 'fulfilled'];
        yield 'an exception' => [static fn(): never => throw new \DomainException('upstream down'), 'rejected'];
        yield 'a promise that rejects' => [static fn(LoopDriver $loop) => Promise::defer(static fn(): never => throw new \DomainException('upstream down'), $loop), 'rejected'];
        yield 'nothing in time' => [static fn(LoopDriver $loop) => Promise::delay(0.05, $loop), 'rejected', 0.01];
    }

    /** @param \Closure(LoopDriver): mixed $operation */
    #[DataProvider('outcomes')]
    #[Test]
    public function aBreakerThatCannotRecordDoesNotKeepTheOutcome(\Closure $operation, string $settled, ?float $timeoutSeconds = null): void
    {
        [$loop, $breaker, $bridge] = $this->bridge();
        $breaker->failure = new \RuntimeException('the breaker cannot record');
        $reported = [];
        $loop->handleErrorsWith(static function (\Throwable $error) use (&$reported): void {
            $reported[] = $error->getMessage();
        });

        $outcome = $this->settle($loop, $bridge->execute(static fn(): mixed => $operation($loop), $timeoutSeconds));

        self::assertSame($settled, $outcome[0]);
        self::assertSame(['the breaker cannot record'], $reported, 'the loop hears of it, once');
    }

    /** @return array{LoopDriver, RecordingCircuitBreaker, CircuitBreakerBridge} */
    private function bridge(?int $retryAfterSeconds = null): array
    {
        $loop = new LoopDriver();
        $breaker = new RecordingCircuitBreaker($retryAfterSeconds);

        return [$loop, $breaker, new CircuitBreakerBridge($breaker, $loop, defaultTimeoutSeconds: 1.0)];
    }

    /**
     * @param \KaririCode\Async\Contract\Promise<mixed> $promise
     * @return array{string, mixed}
     */
    private function settle(LoopDriver $loop, \KaririCode\Async\Contract\Promise $promise): array
    {
        $outcome = ['pending', null];
        $promise->then(
            static function (mixed $value) use (&$outcome): void {
                $outcome = ['fulfilled', $value];
            },
            static function (\Throwable $error) use (&$outcome): void {
                $outcome = ['rejected', $error];
            },
        );
        $loop->run();

        return $outcome;
    }

    #[Group('fail-closed')]
    #[Test]
    public function anInvalidTimeoutIsRefusedBeforeAPermitIsTaken(): void
    {
        $breaker = new RecordingCircuitBreaker();
        $bridge = new CircuitBreakerBridge($breaker, new LoopDriver());

        foreach ([0.0, -1.0, \INF] as $timeout) {
            try {
                $bridge->execute(static fn(): string => 'never', $timeout);
                self::fail((string) $timeout);
            } catch (InvalidConfigurationException $e) {
                self::assertSame(3002, $e->getCode());
            }
        }

        self::assertSame([], $breaker->events, 'no permit was acquired, so none is left unsettled');

        $this->expectException(InvalidConfigurationException::class);
        new CircuitBreakerBridge($breaker, new LoopDriver(), defaultTimeoutSeconds: 0.0);
    }

    #[Group('fail-closed')]
    #[Test]
    public function anOperationThatThrowsIsRecordedAsFailure(): void
    {
        $loop = new LoopDriver();
        $breaker = new RecordingCircuitBreaker();
        $error = null;

        (new CircuitBreakerBridge($breaker, $loop))
            ->execute(static fn(): never => throw new \RuntimeException('sync failure'))
            ->catch(static function (\Throwable $e) use (&$error): void {
                $error = $e->getMessage();
            });
        $loop->run();

        self::assertSame('sync failure', $error);
        self::assertSame(['acquired', 'failure: sync failure'], $breaker->events);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aTimeoutBeforeTheOperationStartsSkipsIt(): void
    {
        $loop = new LoopDriver();
        $breaker = new RecordingCircuitBreaker();
        $bridge = new CircuitBreakerBridge($breaker, $loop);
        $ran = [];

        // Called from a deferred callback, the operation's turn is the next tick; the busy wait after
        // the call outlasts the timeout, and timers are checked before that next tick
        $loop->defer(static function () use ($bridge, &$ran): void {
            $bridge->execute(static function () use (&$ran): string {
                $ran[] = 'operation';

                return 'late';
            }, 0.01)->catch(static fn(): null => null);
            usleep(30_000);
        });
        $loop->run();

        self::assertSame([], $ran, 'the operation never started');
        self::assertCount(2, $breaker->events);
        self::assertSame('acquired', $breaker->events[0]);
        self::assertStringStartsWith('failure: ', $breaker->events[1]);
    }
}
