<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A rejection nobody handled, reported to the loop's error handler with the
 * original failure as previous.
 *
 * Family: Runtime (Spec V4.3.3 §8.4). Built by PromiseException::rejectionUnhandled().
 *
 * @since 4.2.0
 */
final class UnhandledRejectionException extends PromiseException implements Runtime {}
