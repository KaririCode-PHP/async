<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseInspector::class)]
final class PromiseInspectorTest extends TestCase
{
    #[Test]
    public function isPending(): void
    {
        $promise = new Promise();
        $this->assertTrue(PromiseInspector::isPending($promise));
        $this->assertFalse(PromiseInspector::isFulfilled($promise));
        $this->assertFalse(PromiseInspector::isRejected($promise));
        $this->assertFalse(PromiseInspector::isSettled($promise));
    }

    #[Test]
    public function isFulfilled(): void
    {
        $promise = Promise::resolved('ok');
        $this->assertFalse(PromiseInspector::isPending($promise));
        $this->assertTrue(PromiseInspector::isFulfilled($promise));
        $this->assertFalse(PromiseInspector::isRejected($promise));
        $this->assertTrue(PromiseInspector::isSettled($promise));
    }

    #[Test]
    public function isRejected(): void
    {
        $promise = Promise::rejected(new \RuntimeException('fail'));
        $this->assertFalse(PromiseInspector::isPending($promise));
        $this->assertFalse(PromiseInspector::isFulfilled($promise));
        $this->assertTrue(PromiseInspector::isRejected($promise));
        $this->assertTrue(PromiseInspector::isSettled($promise));
    }
}
