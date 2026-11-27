<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * Work was submitted to a stopped worker pool.
 *
 * Family: Configuration (Spec V4.3.3 §8.4). Built by WorkerException::alreadyStopped().
 *
 * @since 4.2.0
 */
final class WorkerMisuseException extends WorkerException implements Configuration {}
