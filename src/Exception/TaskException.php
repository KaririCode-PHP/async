<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

/**
 * Thrown on task scheduling errors: invalid cron expression,
 * scheduler not running, or task timeout.
 *
 * @since 4.0.0
 */
abstract class TaskException extends AsyncException
{
    public static function invalidCronExpression(string $expression): TaskMisuseException
    {
        return new TaskMisuseException("Invalid cron expression: '{$expression}'.", 3040);
    }

    public static function schedulerNotRunning(): TaskMisuseException
    {
        return new TaskMisuseException('Task scheduler is not running.', 3041);
    }

    public static function executionTimeout(string $taskId, float $timeoutSeconds): TaskTimeoutException
    {
        return new TaskTimeoutException(
            "Task {$taskId} exceeded timeout of {$timeoutSeconds}s.",
            3042,
        );
    }
}
