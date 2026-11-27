<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The worker pool had no capacity, or a worker failed while running a task.
 *
 * Family: Runtime (Spec V4.3.3 §8.4). Built by WorkerException::poolExhausted(), WorkerException::workerCrashed().
 *
 * @since 4.2.0
 */
final class WorkerFailureException extends WorkerException implements Runtime {}
