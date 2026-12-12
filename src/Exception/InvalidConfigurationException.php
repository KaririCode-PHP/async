<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A value the application configured breaks its rule: a worker count or
 * an interval out of range, a channel capacity below 1, a cron expression
 * that is not five valid fields, a container whose EventLoop binding does
 * not resolve to an event loop. Found when the object is built or the
 * value is first used, never later.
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
 *     new BufferedChannel($loop, 0);   // InvalidConfigurationException 3024
 *
 * References: KaririCode Spec V4.3.3 §8.4, E-047; ADR-005; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidConfigurationException extends ConfigurationException
{
    /**
     * @param string $field the configuration field, named by this package
     * @param string $rule  what the value must be, in this package's words
     */
    public static function invalidValue(string $field, string $rule): self
    {
        return new self(AsCode::InvalidConfiguration, sprintf('Invalid async configuration: %s %s.', self::quote($field), $rule));
    }

    public static function invalidCapacity(int $capacity): self
    {
        return new self(AsCode::InvalidCapacity, sprintf('A buffered channel holds at least 1 value; capacity %d given.', $capacity));
    }

    /**
     * @param string $reason which field is wrong, in this package's words
     */
    public static function invalidCronExpression(string $expression, string $reason): self
    {
        return new self(AsCode::InvalidCronExpression, sprintf('Invalid cron expression %s: %s.', self::quote($expression), $reason));
    }
}
