<?php

declare(strict_types=1);

namespace KaririCode\Async\ValueObject;

use KaririCode\Async\Exception\InvalidSettingException;

/**
 * Every limit of a WorkerPool: how many tasks run at once, how many may wait,
 * and when a task that returns a pending promise frees its slot.
 *
 * Preconditions: workerCount and maxFibersPerWorker are 1 or more and
 * maxBacklog 0 or more, or InvalidSettingException (3002). With
 * holdUntilSettled no task returns the promise of another task of the pool:
 * when such tasks hold every slot, none goes on.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\Async\Exception\WorkerCapacityException;
 * use KaririCode\Async\ValueObject\PoolLimits;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $pool = WorkerPool::within(new PoolLimits(workerCount: 1, maxFibersPerWorker: 1, maxBacklog: 1), LoopFactory::create());
 * $pool->submit(static fn (): string => 'runs');
 * $pool->submit(static fn (): string => 'waits');
 *
 * try {
 *     $pool->submit(static fn (): string => 'one too many');
 * } catch (WorkerCapacityException $full) {
 *     assert($full->maxBacklog === 1);
 * }
 * assert(isset($full));
 * ```
 *
 * References: ADR-004 (Fiber-Based Worker Pool).
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 *
 * @since 7.0.0
 *
 * @api
 */
final readonly class PoolLimits
{
    /**
     * @param int|null $maxBacklog       the most tasks that wait for a slot; null for no limit
     * @param bool     $holdUntilSettled whether a task that returns a pending promise keeps its slot until that settles
     */
    public function __construct(
        public int $workerCount = 4,
        public int $maxFibersPerWorker = 16,
        public ?int $maxBacklog = null,
        public bool $holdUntilSettled = false,
    ) {
        if ($workerCount < 1) {
            throw InvalidSettingException::belowOne('workerCount');
        }

        if ($maxFibersPerWorker < 1) {
            throw InvalidSettingException::belowOne('maxFibersPerWorker');
        }

        if ($maxBacklog !== null && $maxBacklog < 0) {
            throw InvalidSettingException::belowZero('maxBacklog');
        }
    }
}
