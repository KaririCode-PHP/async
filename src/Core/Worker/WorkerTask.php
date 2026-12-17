<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Worker;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;

/**
 * A task waiting in a WorkerPool backlog: the callable, the Deferred its
 * result settles and its priority.
 *
 * Preconditions: built by WorkerPool; execute() runs the callable once.
 *
 * Thread-safety: belongs to one pool.
 *
 * Side effects: execute() runs the task.
 *
 * Example:
 *
 *     $task = new WorkerTask(static fn (): int => 42, new Deferred($loop), TaskPriority::High);
 *     $task->deferred->resolve($task->execute());
 *
 * References: ADR-004 (Fiber-Based Worker Pool).
 *
 * @internal WorkerPool's backlog entry; outside the semantic-versioning promise.
 *
 * @see https://github.com/KaririCode-PHP/async
 *
 * @template TResult
 *
 * @since 4.0.0
 */
final class WorkerTask
{
    /** @var callable(): TResult */
    private $callable;

    /**
     * @param callable(): TResult $callable
     * @param Deferred<TResult>   $deferred
     */
    public function __construct(
        callable $callable,
        public readonly Deferred $deferred,
        public readonly TaskPriority $priority = TaskPriority::Normal,
    ) {
        $this->callable = $callable;
    }

    /**
     * @return TResult
     */
    public function execute(): mixed
    {
        return ($this->callable)();
    }
}
