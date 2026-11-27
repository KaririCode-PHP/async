<?php

declare(strict_types=1);

namespace KaririCode\Async\ValueObject;

use KaririCode\Async\Exception\InvalidConfigurationException;

/**
 * Immutable configuration for the async subsystem.
 *
 * Example:
 *
 *     use KaririCode\Async\ValueObject\AsyncConfiguration;
 *
 *     $config = new AsyncConfiguration(maxWorkers: 8, defaultChannelBuffer: 128);
 *
 * @since 4.0.0
 */
final readonly class AsyncConfiguration
{
    public function __construct(
        public int $maxWorkers = 4,
        public int $defaultChannelBuffer = 0,
        public float $schedulerTickIntervalSeconds = 0.01,
        public bool $enableMetrics = false,
    ) {
        match (true) {
            $maxWorkers < 1 => throw InvalidConfigurationException::invalidValue('maxWorkers', 'must be >= 1'),
            $defaultChannelBuffer < 0 => throw InvalidConfigurationException::invalidValue('defaultChannelBuffer', 'must be >= 0'),
            $schedulerTickIntervalSeconds <= 0.0 => throw InvalidConfigurationException::invalidValue('schedulerTickIntervalSeconds', 'must be > 0'),
            default => null,
        };
    }
}
