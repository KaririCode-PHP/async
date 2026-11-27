<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Enum;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Enum\WorkerStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseState::class)]
#[CoversClass(TaskPriority::class)]
#[CoversClass(WorkerStatus::class)]
final class EnumTest extends TestCase
{
    // ── PromiseState ──────────────────────────────────────────────

    public function testPromiseStatePendingIsNotSettled(): void
    {
        $this->assertFalse(PromiseState::Pending->isSettled());
    }

    public function testPromiseStateFulfilledIsSettled(): void
    {
        $this->assertTrue(PromiseState::Fulfilled->isSettled());
    }

    public function testPromiseStateRejectedIsSettled(): void
    {
        $this->assertTrue(PromiseState::Rejected->isSettled());
    }

    public function testPromiseStateValues(): void
    {
        $this->assertSame('pending', PromiseState::Pending->value);
        $this->assertSame('fulfilled', PromiseState::Fulfilled->value);
        $this->assertSame('rejected', PromiseState::Rejected->value);
    }

    // ── TaskPriority ──────────────────────────────────────────────

    public function testTaskPriorityOrdering(): void
    {
        // Lower int = higher priority
        $this->assertLessThan(TaskPriority::High->value, TaskPriority::Critical->value);
        $this->assertLessThan(TaskPriority::Normal->value, TaskPriority::High->value);
        $this->assertLessThan(TaskPriority::Low->value, TaskPriority::Normal->value);
        $this->assertLessThan(TaskPriority::Idle->value, TaskPriority::Low->value);
    }

    // ── WorkerStatus ──────────────────────────────────────────────

    public function testWorkerStatusIsActive(): void
    {
        $this->assertTrue(WorkerStatus::Idle->isActive());
        $this->assertTrue(WorkerStatus::Running->isActive());
        $this->assertFalse(WorkerStatus::Stopped->isActive());
    }

    public function testWorkerStatusValues(): void
    {
        $this->assertSame('idle', WorkerStatus::Idle->value);
        $this->assertSame('running', WorkerStatus::Running->value);
        $this->assertSame('stopped', WorkerStatus::Stopped->value);
    }
}
