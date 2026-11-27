<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A task was scheduled with an invalid cron expression or on a stopped
 * scheduler.
 *
 * Family: Configuration (Spec V4.3.3 §8.4). Built by TaskException::invalidCronExpression(), TaskException::schedulerNotRunning().
 *
 * @since 4.2.0
 */
final class TaskMisuseException extends TaskException implements Configuration {}
