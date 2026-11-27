<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

/**
 * Thrown on worker lifecycle errors: pool exhaustion,
 * worker crash, or task rejection.
 *
 * References: ADR-004 (Fiber-Based Worker Pool with Least-Loaded Dispatch).
 *
 * @since 4.0.0
 */
abstract class WorkerException extends AsyncException
{
    public static function poolExhausted(int $maxWorkers): WorkerFailureException
    {
        return new WorkerFailureException("Worker pool exhausted (max: {$maxWorkers}).", 3030);
    }

    public static function workerCrashed(string $workerId, \Throwable $cause): WorkerFailureException
    {
        return new WorkerFailureException(
            "Worker {$workerId} crashed: {$cause->getMessage()}",
            3031,
            $cause,
        );
    }

    public static function alreadyStopped(): WorkerMisuseException
    {
        return new WorkerMisuseException('Worker pool is already stopped.', 3032);
    }
}
