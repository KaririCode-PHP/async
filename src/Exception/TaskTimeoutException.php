<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A scheduled task ran past its time budget.
 *
 * Family: Runtime (Spec V4.3.3 §8.4). Built by TaskException::executionTimeout().
 *
 * @since 4.2.0
 */
final class TaskTimeoutException extends TaskException implements Runtime {}
