<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Exception\AggregateException;
use KaririCode\Async\Exception\NothingToAwaitException;
use KaririCode\EventLoop\LoopDriver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseAggregator::class)]
#[CoversClass(AggregateException::class)]
#[CoversClass(NothingToAwaitException::class)]
final class PromiseAggregatorTest extends TestCase
{
    private PromiseAggregator $aggregator;

    protected function setUp(): void
    {
        $this->aggregator = new PromiseAggregator();
    }

    // ── all ────────────────────────────────────────────────────────

    #[Test]
    public function allResolvesWithEmptyArray(): void
    {
        /** @var list<Promise<int>> $none */
        $none = [];
        $result = $this->aggregator->all($none)->wait();
        $this->assertSame([], $result);
    }

    #[Test]
    public function allResolvesWhenAllFulfill(): void
    {
        $promises = [
            Promise::resolved(1),
            Promise::resolved(2),
            Promise::resolved(3),
        ];

        $result = $this->aggregator->all($promises)->wait();
        $this->assertSame([1, 2, 3], $result);
    }

    #[Test]
    public function allRejectsOnFirstRejection(): void
    {
        $promises = [
            Promise::resolved(1),
            Promise::rejected(new \RuntimeException('fail')),
            Promise::resolved(3),
        ];

        $promise = $this->aggregator->all($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    #[Test]
    public function allPreservesKeys(): void
    {
        $promises = [
            'a' => Promise::resolved('alpha'),
            'b' => Promise::resolved('beta'),
        ];

        $result = $this->aggregator->all($promises)->wait();
        $this->assertSame(['a' => 'alpha', 'b' => 'beta'], $result);
    }

    // ── race ───────────────────────────────────────────────────────

    #[Test]
    public function raceResolvesWithFirstFulfilled(): void
    {
        $promises = [
            Promise::resolved('first'),
            Promise::resolved('second'),
        ];

        $result = $this->aggregator->race($promises)->wait();
        $this->assertSame('first', $result);
    }

    #[Test]
    public function raceRejectsWithFirstRejected(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('fast fail')),
            Promise::resolved('slow'),
        ];

        $promise = $this->aggregator->race($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    #[Test]
    public function raceWithEmptyArrayNeverSettles(): void
    {
        /** @var list<Promise<int>> $none */
        $none = [];
        $promise = $this->aggregator->race($none);
        $this->assertSame(PromiseState::Pending, $promise->state);
    }

    // ── any ────────────────────────────────────────────────────────

    #[Test]
    public function anyResolvesWithFirstFulfillment(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('r1')),
            Promise::resolved('success'),
            Promise::rejected(new \RuntimeException('r2')),
        ];

        $result = $this->aggregator->any($promises)->wait();
        $this->assertSame('success', $result);
    }

    #[Test]
    public function anyRejectsWithAggregateWhenAllReject(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('r1')),
            Promise::rejected(new \RuntimeException('r2')),
        ];

        $promise = $this->aggregator->any($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);

        $reasons = null;

        try {
            $promise->wait();
        } catch (AggregateException $e) {
            $reasons = $e->reasons;
        }

        $this->assertCount(2, $reasons);
    }

    #[Test]
    public function anyWithEmptyArrayRejects(): void
    {
        /** @var list<Promise<int>> $none */
        $none = [];
        $promise = $this->aggregator->any($none);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── allSettled ─────────────────────────────────────────────────

    #[Test]
    public function allSettledResolvesWithEmptyArray(): void
    {
        $result = $this->aggregator->allSettled([])->wait();
        $this->assertSame([], $result);
    }

    #[Test]
    public function allSettledCollectsBothOutcomes(): void
    {
        $error = new \RuntimeException('err');
        $promises = [
            Promise::resolved('ok'),
            Promise::rejected($error),
        ];

        $results = $this->aggregator->allSettled($promises)->wait();

        $this->assertSame([
            ['status' => 'fulfilled', 'value' => 'ok'],
            ['status' => 'rejected', 'reason' => $error],
        ], $results);
    }

    #[Test]
    public function allSettledNeverRejects(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('a')),
            Promise::rejected(new \RuntimeException('b')),
        ];

        $promise = $this->aggregator->allSettled($promises);

        // allSettled always fulfills
        $this->assertSame(PromiseState::Fulfilled, $promise->state);
    }

    #[Test]
    public function resultsKeepTheInputsKeysAndOrderWhateverOrderThePromisesSettleIn(): void
    {
        $loop = new LoopDriver();
        $aggregator = new PromiseAggregator($loop);
        $later = static fn(float $seconds, string $value): Deferred => self::settleLater($loop, $seconds, $value);
        $inputs = static fn(): array => ['user' => $later(0.03, 'ana')->promise, 'orders' => $later(0.01, '3')->promise, 7 => $later(0.02, 'x')->promise];

        $all = $aggregator->all($inputs());
        $settled = $aggregator->allSettled($inputs());
        $loop->run();

        self::assertSame(['user' => 'ana', 'orders' => '3', 7 => 'x'], $all->wait());
        self::assertSame(['user', 'orders', 7], array_keys($settled->wait()));
    }

    #[Test]
    public function anyReportsTheReasonsInInputOrder(): void
    {
        $loop = new LoopDriver();
        $first = new Deferred($loop);
        $second = new Deferred($loop);
        $any = (new PromiseAggregator($loop))->any(['a' => $first->promise, 'b' => $second->promise]);

        $loop->delay(0.02, static fn() => $first->reject(new \RuntimeException('a')));
        $loop->delay(0.01, static fn() => $second->reject(new \RuntimeException('b')));
        $loop->run();

        try {
            $any->wait();
            self::fail('every promise rejected');
        } catch (AggregateException $e) {
            self::assertSame(['a', 'b'], array_map(static fn(\Throwable $r): string => $r->getMessage(), $e->reasons));
            self::assertSame($e->reasons[0], $e->getPrevious(), 'the first reason is chained');
            self::assertSame(3014, $e->getCode());
            self::assertSame('[AS_3014] All 2 promise(s) were rejected; the reasons are in $reasons, the first is chained.', $e->getMessage());
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function anyOfNothingIsMisuse(): void
    {
        $this->expectExceptionObject(NothingToAwaitException::forAny());

        /** @var list<Promise<int>> $none */
        $none = [];
        $this->aggregator->any($none)->wait();
    }

    /** @return Deferred<string> */
    private static function settleLater(LoopDriver $loop, float $seconds, string $value): Deferred
    {
        /** @var Deferred<string> $deferred */
        $deferred = new Deferred($loop);
        $loop->delay($seconds, static fn() => $deferred->resolve($value));

        return $deferred;
    }

    #[Test]
    public function onceDecidedLaterSettlementsChangeNothing(): void
    {
        $loop = new LoopDriver();
        $aggregator = new PromiseAggregator($loop);
        [$a, $b, $c, $d] = [new Deferred($loop), new Deferred($loop), new Deferred($loop), new Deferred($loop)];
        $promises = [$a->promise, $b->promise, $c->promise, $d->promise];
        $all = $aggregator->all($promises);
        $race = $aggregator->race($promises);
        $any = $aggregator->any($promises);

        $a->reject(new \RuntimeException('first')); // decides all() and race()
        $b->resolve('second');                     // decides any()
        $c->resolve('third');                      // too late for all three
        $d->reject(new \RuntimeException('fourth'));
        $loop->run();

        self::assertSame('second', $any->wait());
        foreach ([$all, $race] as $decided) {
            try {
                $decided->wait();
                self::fail('rejected by the first settlement');
            } catch (\RuntimeException $e) {
                self::assertSame('first', $e->getMessage());
            }
        }
    }

    #[Test]
    public function aRaceOrAnyWonByAFulfilmentIgnoresALateRejection(): void
    {
        $loop = new LoopDriver();
        [$a, $b] = [new Deferred($loop), new Deferred($loop)];
        $race = (new PromiseAggregator($loop))->race([$a->promise, $b->promise]);
        $any = (new PromiseAggregator($loop))->any([$a->promise, $b->promise]);

        $a->resolve('winner');
        $b->reject(new \RuntimeException('late'));
        $loop->run();

        self::assertSame(['winner', 'winner'], [$race->wait(), $any->wait()]);
    }

    #[Test]
    public function aGeneratorOfPromisesIsAcceptedWithItsKeys(): void
    {
        $promises = (static function (): \Generator {
            yield 'a' => Promise::resolved(1);
            yield 'b' => Promise::resolved(2);
        })();

        self::assertSame(['a' => 1, 'b' => 2], $this->aggregator->all($promises)->wait());
    }
}
