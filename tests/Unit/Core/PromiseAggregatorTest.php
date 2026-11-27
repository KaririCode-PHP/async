<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\AggregateException;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\Async\Enum\PromiseState;
use PHPUnit\Framework\TestCase;

final class PromiseAggregatorTest extends TestCase
{
    private PromiseAggregator $aggregator;

    protected function setUp(): void
    {
        $this->aggregator = new PromiseAggregator();
    }

    // ── all ────────────────────────────────────────────────────────

    public function testAllResolvesWithEmptyArray(): void
    {
        $result = $this->aggregator->all([])->wait();
        $this->assertSame([], $result);
    }

    public function testAllResolvesWhenAllFulfill(): void
    {
        $promises = [
            Promise::resolved(1),
            Promise::resolved(2),
            Promise::resolved(3),
        ];

        $result = $this->aggregator->all($promises)->wait();
        $this->assertSame([1, 2, 3], $result);
    }

    public function testAllRejectsOnFirstRejection(): void
    {
        $promises = [
            Promise::resolved(1),
            Promise::rejected(new \RuntimeException('fail')),
            Promise::resolved(3),
        ];

        $promise = $this->aggregator->all($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testAllPreservesKeys(): void
    {
        $promises = [
            'a' => Promise::resolved('alpha'),
            'b' => Promise::resolved('beta'),
        ];

        $result = $this->aggregator->all($promises)->wait();
        $this->assertSame(['a' => 'alpha', 'b' => 'beta'], $result);
    }

    // ── race ───────────────────────────────────────────────────────

    public function testRaceResolvesWithFirstFulfilled(): void
    {
        $promises = [
            Promise::resolved('first'),
            Promise::resolved('second'),
        ];

        $result = $this->aggregator->race($promises)->wait();
        $this->assertSame('first', $result);
    }

    public function testRaceRejectsWithFirstRejected(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('fast fail')),
            Promise::resolved('slow'),
        ];

        $promise = $this->aggregator->race($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    public function testRaceWithEmptyArrayNeverSettles(): void
    {
        $promise = $this->aggregator->race([]);
        $this->assertSame(PromiseState::Pending, $promise->state);
    }

    // ── any ────────────────────────────────────────────────────────

    public function testAnyResolvesWithFirstFulfillment(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('r1')),
            Promise::resolved('success'),
            Promise::rejected(new \RuntimeException('r2')),
        ];

        $result = $this->aggregator->any($promises)->wait();
        $this->assertSame('success', $result);
    }

    public function testAnyRejectsWithAggregateWhenAllReject(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('r1')),
            Promise::rejected(new \RuntimeException('r2')),
        ];

        $promise = $this->aggregator->any($promises);
        $this->assertSame(PromiseState::Rejected, $promise->state);

        try {
            $promise->wait();
            $this->fail('Expected AggregateException');
        } catch (AggregateException $e) {
            $this->assertCount(2, $e->reasons);
        }
    }

    public function testAnyWithEmptyArrayRejects(): void
    {
        $promise = $this->aggregator->any([]);
        $this->assertSame(PromiseState::Rejected, $promise->state);
    }

    // ── allSettled ─────────────────────────────────────────────────

    public function testAllSettledResolvesWithEmptyArray(): void
    {
        $result = $this->aggregator->allSettled([])->wait();
        $this->assertSame([], $result);
    }

    public function testAllSettledCollectsBothOutcomes(): void
    {
        $error = new \RuntimeException('err');
        $promises = [
            Promise::resolved('ok'),
            Promise::rejected($error),
        ];

        $results = $this->aggregator->allSettled($promises)->wait();

        $this->assertSame('fulfilled', $results[0]['status']);
        $this->assertSame('ok', $results[0]['value']);

        $this->assertSame('rejected', $results[1]['status']);
        $this->assertSame($error, $results[1]['reason']);
    }

    public function testAllSettledNeverRejects(): void
    {
        $promises = [
            Promise::rejected(new \RuntimeException('a')),
            Promise::rejected(new \RuntimeException('b')),
        ];

        $promise = $this->aggregator->allSettled($promises);

        // allSettled always fulfills
        $this->assertSame(PromiseState::Fulfilled, $promise->state);
    }
}
