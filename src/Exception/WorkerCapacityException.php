<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A FiberWorker already runs as many fibers as it may; the task was not
 * accepted. The same submission succeeds once a fiber finishes, and a
 * WorkerPool queues the task instead of throwing this.
 *
 * ARFA 1.3: P5. Spec V4.3.3: final, a kariricode/contract Runtime failure,
 * built by a named constructor.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $worker = new FiberWorker('io', $loop, maxConcurrentFibers: 1);
 *     $worker->submit($first);
 *     $worker->submit($second);   // WorkerCapacityException 3030
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-004 (Fiber-Based Worker
 * Pool); ADR-005.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class WorkerCapacityException extends RuntimeException
{
    public static function atCapacity(int $maxConcurrentFibers): self
    {
        return new self(AsCode::WorkerAtCapacity, sprintf('The worker already runs its maximum of %d fiber(s).', $maxConcurrentFibers));
    }
}
