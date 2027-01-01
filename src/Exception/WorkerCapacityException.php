<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\RuntimeException;

// ── Exception: WorkerCapacityException ───────────────────────────────
// A worker, or a pool, already at its limit (code 3030).
// ─────────────────────────────────────────────────────────────────────

/**
 * A task submitted to a FiberWorker that already runs its maximum of
 * fibers, or to a WorkerPool whose workers and backlog are full: capacity
 * the process lacks, not a quota of the caller, so the family is Runtime,
 * as kariricode/contract sets for a full pool.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Runtime failure, code AS_3030
 * (AsCode::WorkerAtCapacity). Its private constructor fixes the code; each
 * named constructor states one rule.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\Async\Exception\WorkerCapacityException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $worker = new FiberWorker('importer', LoopFactory::create(), maxConcurrentFibers: 1);
 * $worker->submit(static fn (): int => 1);
 *
 * try {
 *     $worker->submit(static fn (): int => 2);
 * } catch (WorkerCapacityException $refused) {
 *     assert($refused->maxConcurrentFibers === 1);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-004; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class WorkerCapacityException extends RuntimeException implements AsyncException
{
    /** The most fibers the worker runs at once. */
    public private(set) int $maxConcurrentFibers = 0;

    /** The most tasks that wait in a pool, when its backlog was full. */
    public private(set) ?int $maxBacklog = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::WorkerAtCapacity, message: $message);
    }

    public static function atCapacity(int $maxConcurrentFibers): self
    {
        $failure = new self('The worker already runs its maximum of ' . $maxConcurrentFibers . ' fiber(s).');
        $failure->maxConcurrentFibers = $maxConcurrentFibers;

        return $failure;
    }

    public static function backlogFull(int $maxBacklog): self
    {
        $failure = new self('Every worker of the pool is full, and the backlog already holds its maximum of ' . $maxBacklog . ' task(s).');
        $failure->maxBacklog = $maxBacklog;

        return $failure;
    }
}
