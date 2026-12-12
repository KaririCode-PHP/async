<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A task was submitted to a worker or pool after stop() or shutdown(), or
 * was still waiting in a pool's backlog when the pool shut down.
 *
 * ARFA 1.3: P5. Spec V4.3.3: final, a kariricode/contract Configuration
 * failure, built by a named constructor.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $pool->shutdown();
 *     $pool->submit($task);   // WorkerMisuseException 3032
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-004 (Fiber-Based Worker
 * Pool); ADR-005.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class WorkerMisuseException extends ConfigurationException
{
    public static function stopped(): self
    {
        return new self(AsCode::WorkerStopped, 'The worker was stopped and accepts no task.');
    }
}
