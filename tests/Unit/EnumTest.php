<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Enum;

use KaririCode\Async\Enum\PromiseState;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\Enum\WorkerStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PromiseState::class)]
#[CoversClass(TaskPriority::class)]
#[CoversClass(WorkerStatus::class)]
final class EnumTest extends TestCase
{
    // ── PromiseState ──────────────────────────────────────────────

    #[Test]
    public function promiseStatePendingIsNotSettled(): void
    {
        $this->assertFalse(PromiseState::Pending->isSettled());
    }

    #[Test]
    public function promiseStateFulfilledIsSettled(): void
    {
        $this->assertTrue(PromiseState::Fulfilled->isSettled());
    }

    #[Test]
    public function promiseStateRejectedIsSettled(): void
    {
        $this->assertTrue(PromiseState::Rejected->isSettled());
    }

    #[Test]
    public function promiseStateValues(): void
    {
        $this->assertSame('pending', PromiseState::Pending->value);
        $this->assertSame('fulfilled', PromiseState::Fulfilled->value);
        $this->assertSame('rejected', PromiseState::Rejected->value);
    }

    // ── TaskPriority ──────────────────────────────────────────────

    #[Test]
    public function taskPriorityOrdering(): void
    {
        // Lower int = higher priority
        $this->assertLessThan(TaskPriority::High->value, TaskPriority::Critical->value);
        $this->assertLessThan(TaskPriority::Normal->value, TaskPriority::High->value);
        $this->assertLessThan(TaskPriority::Low->value, TaskPriority::Normal->value);
        $this->assertLessThan(TaskPriority::Idle->value, TaskPriority::Low->value);
    }

    // ── WorkerStatus ──────────────────────────────────────────────

    #[Test]
    public function workerStatusIsActive(): void
    {
        $this->assertTrue(WorkerStatus::Idle->isActive());
        $this->assertTrue(WorkerStatus::Running->isActive());
        $this->assertFalse(WorkerStatus::Stopped->isActive());
    }

    #[Test]
    public function workerStatusValues(): void
    {
        $this->assertSame('idle', WorkerStatus::Idle->value);
        $this->assertSame('running', WorkerStatus::Running->value);
        $this->assertSame('stopped', WorkerStatus::Stopped->value);
    }
}
