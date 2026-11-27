<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

/**
 * Thrown on channel operations: send/receive on closed channel,
 * buffer overflow, or iteration errors.
 *
 * @since 4.0.0
 */
abstract class ChannelException extends AsyncException
{
    public static function closed(): ChannelStateException
    {
        return new ChannelStateException('Channel is closed.', 3020);
    }

    public static function bufferFull(int $capacity): ChannelStateException
    {
        return new ChannelStateException("Channel buffer full (capacity: {$capacity}).", 3021);
    }

    public static function empty(): ChannelStateException
    {
        return new ChannelStateException('Channel is empty.', 3022);
    }

    public static function outsideFiber(string $operation): ChannelMisuseException
    {
        return new ChannelMisuseException("{$operation} must be called from a Fiber (FiberWorker runs tasks in fibers).", 3023);
    }

    public static function invalidCapacity(int $capacity): ChannelMisuseException
    {
        return new ChannelMisuseException("Buffer capacity must be >= 1, {$capacity} given.", 3024);
    }
}
