<?php

declare(strict_types=1);

namespace KaririCode\Async\ValueObject;

use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\InvalidSettingException;

/**
 * What AsyncServiceProvider builds its services with: the number of
 * workers of the WorkerPool and the buffer each BroadcastChannel
 * subscriber gets.
 *
 * Preconditions: both values are at least 1 (InvalidConfigurationException
 * 3002 otherwise).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\ValueObject\AsyncConfiguration;
 *
 * $config = new AsyncConfiguration(maxWorkers: 8, broadcastBufferCapacity: 128);
 *
 * assert($config->maxWorkers === 8 && $config->broadcastBufferCapacity === 128);
 * ```
 *
 * References: ADR-004 (Fiber-Based Worker Pool); ADR-002 (CSP-Style
 * Channels).
 *
 * @see https://github.com/KaririCode-PHP/async
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class AsyncConfiguration
{
    public function __construct(
        public int $maxWorkers = 4,
        public int $broadcastBufferCapacity = 64,
    ) {
        if ($maxWorkers < 1) {
            throw InvalidSettingException::belowOne('maxWorkers');
        }

        if ($broadcastBufferCapacity < 1) {
            throw InvalidSettingException::belowOne('broadcastBufferCapacity');
        }
    }
}
