<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core;

use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseInspector::class)]
final class PromiseInspectorTest extends TestCase
{
    public function testIsPending(): void
    {
        $promise = new Promise();
        $this->assertTrue(PromiseInspector::isPending($promise));
        $this->assertFalse(PromiseInspector::isFulfilled($promise));
        $this->assertFalse(PromiseInspector::isRejected($promise));
        $this->assertFalse(PromiseInspector::isSettled($promise));
    }

    public function testIsFulfilled(): void
    {
        $promise = Promise::resolved('ok');
        $this->assertFalse(PromiseInspector::isPending($promise));
        $this->assertTrue(PromiseInspector::isFulfilled($promise));
        $this->assertFalse(PromiseInspector::isRejected($promise));
        $this->assertTrue(PromiseInspector::isSettled($promise));
    }

    public function testIsRejected(): void
    {
        $promise = Promise::rejected(new \RuntimeException('fail'));
        $this->assertFalse(PromiseInspector::isPending($promise));
        $this->assertFalse(PromiseInspector::isFulfilled($promise));
        $this->assertTrue(PromiseInspector::isRejected($promise));
        $this->assertTrue(PromiseInspector::isSettled($promise));
    }
}
