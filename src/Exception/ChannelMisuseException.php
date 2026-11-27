<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * The channel was misused: a blocking call outside a fiber or an invalid
 * capacity.
 *
 * Family: Configuration (Spec V4.3.3 §8.4). Built by ChannelException::outsideFiber(), ChannelException::invalidCapacity().
 *
 * @since 4.2.0
 */
final class ChannelMisuseException extends ChannelException implements Configuration {}
