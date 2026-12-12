<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A promise was used against its rules: resolved with itself (Promise/A+
 * §2.3.1), waited for without a loop that could settle it, or asked to
 * settle from no promises at all. Each is a bug in the calling code.
 *
 * ARFA 1.3: P5. Spec V4.3.3: final, a kariricode/contract Configuration
 * failure, built by named constructors.
 *
 * Preconditions: none.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new Promise())->wait();   // PromiseMisuseException 3015: no loop could settle it
 *
 * References: KaririCode Spec V4.3.3 §8.4; Promises/A+ §2.3.1; ADR-001;
 * ADR-005.
 *
 * @see https://promisesaplus.com/#point-48
 *
 * @api
 */
final class PromiseMisuseException extends ConfigurationException
{
    public static function resolvedWithItself(): self
    {
        return new self(AsCode::ResolvedWithItself, 'A promise cannot be resolved with itself.');
    }

    public static function waitWithoutLoop(): self
    {
        return new self(AsCode::WaitWithoutLoop, 'A pending promise without an event loop cannot be waited for: nothing could settle it.');
    }

    /**
     * @param string $method the aggregator method, named by this package
     */
    public static function nothingToAwait(string $method): self
    {
        return new self(AsCode::NothingToAwait, sprintf('%s needs at least one promise.', self::quote($method)));
    }
}
