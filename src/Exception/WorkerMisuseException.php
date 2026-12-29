<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: WorkerMisuseException ─────────────────────────────────
// A task given to a stopped worker or pool (code 3032).
// ─────────────────────────────────────────────────────────────────────

/**
 * A task submitted to a worker after stop() or to a pool after shutdown(),
 * or one still in the pool's backlog at shutdown().
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3032
 * (AsCode::WorkerStopped). Its private constructor fixes the code; each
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
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\WorkerMisuseException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $pool = new WorkerPool(LoopFactory::create());
 * $pool->shutdown();
 *
 * try {
 *     $pool->submit(static fn (): int => 1);
 * } catch (WorkerMisuseException $refused) {
 *     assert($refused->errorCode === AsCode::WorkerStopped);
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
final class WorkerMisuseException extends ConfigurationException implements AsyncException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::WorkerStopped, message: $message);
    }

    public static function stopped(): self
    {
        return new self('The worker was stopped and accepts no task.');
    }
}
