<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Enum\PromiseState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Deferred::class)]
#[CoversClass(Promise::class)]
final class DeferredTest extends TestCase
{
    public function testPromiseStartsPending(): void
    {
        $deferred = new Deferred();
        $this->assertSame(PromiseState::Pending, $deferred->promise->state);
    }

    public function testResolveFulfillsThePromise(): void
    {
        $deferred = new Deferred();
        $deferred->resolve('hello');

        $this->assertSame(PromiseState::Fulfilled, $deferred->promise->state);
        $this->assertSame('hello', $deferred->promise->wait());
    }

    public function testRejectRejectsThePromise(): void
    {
        $deferred = new Deferred();
        $deferred->reject(new \RuntimeException('fail'));

        $this->assertSame(PromiseState::Rejected, $deferred->promise->state);

        $this->expectException(\RuntimeException::class);
        $deferred->promise->wait();
    }

    public function testPromiseReturnsSameInstance(): void
    {
        $deferred = new Deferred();
        $this->assertSame($deferred->promise, $deferred->promise);
    }
}
