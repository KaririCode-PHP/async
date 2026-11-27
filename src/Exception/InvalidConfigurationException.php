<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * AsyncConfiguration was given a value outside its allowed range.
 *
 * Family: Configuration (Spec V4.3.3 §8.4); raised by AsyncConfiguration's
 * constructor, so an illegal configuration cannot exist (§6).
 *
 * Example:
 *
 *     use KaririCode\Async\ValueObject\AsyncConfiguration;
 *
 *     new AsyncConfiguration(maxWorkers: 0); // InvalidConfigurationException (3002)
 *
 * @since 4.2.0
 */
final class InvalidConfigurationException extends AsyncException implements Configuration
{
    public static function invalidValue(string $field, string $rule): self
    {
        return new self("Invalid async configuration: {$field} {$rule}.", 3002);
    }
}
