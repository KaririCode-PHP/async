<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

/**
 * Thrown on invalid promise operations: double-settlement,
 * accessing value before settlement, or resolution cycles.
 *
 * @since 4.0.0
 */
abstract class PromiseException extends AsyncException
{
    public static function alreadySettled(): PromiseMisuseException
    {
        return new PromiseMisuseException('Promise has already been settled.', 3010);
    }

    public static function notSettled(): PromiseMisuseException
    {
        return new PromiseMisuseException('Promise has not been settled yet.', 3011);
    }

    public static function resolutionCycle(): PromiseMisuseException
    {
        return new PromiseMisuseException('A promise cannot be resolved with itself.', 3012);
    }

    public static function rejectionUnhandled(\Throwable $reason): UnhandledRejectionException
    {
        return new UnhandledRejectionException(
            "Unhandled promise rejection: {$reason->getMessage()}",
            3013,
            $reason,
        );
    }

    public static function waitWithoutLoop(): PromiseMisuseException
    {
        return new PromiseMisuseException('Cannot wait for a pending promise without an event loop: nothing could settle it.', 3015);
    }

    public static function emptyAggregate(string $method): PromiseMisuseException
    {
        return new PromiseMisuseException("No promises provided to {$method}().", 3016);
    }
}
