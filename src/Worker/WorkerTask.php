<?php

declare(strict_types=1);

namespace KaririCode\Async\Worker;

use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Enum\TaskPriority;

/**
 * Internal task envelope used by the worker pool.
 *
 * Pairs a callable with its Deferred resolver and priority for
 * scheduling decisions.
 *
 * @template TResult
 *
 * @internal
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
        public readonly float $enqueuedAt = 0.0,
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
