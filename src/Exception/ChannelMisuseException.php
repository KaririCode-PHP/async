<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A channel was used against its rules: a value sent on a closed channel
 * (or a sender still waiting when the channel closed), null sent (null is
 * the close signal), a send that would wait on a full buffer, or any wait,
 * outside a fiber. As in Go, these are bugs in the protocol between the
 * parties, not conditions to retry.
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
 *     $channel->close();
 *     $channel->send('late');   // ChannelMisuseException 3020
 *
 * References: KaririCode Spec V4.3.3 §8.4; ADR-002 (CSP-Style Channels);
 * ADR-003 (Null Sentinel Protocol); ADR-005.
 *
 * @see https://go.dev/ref/spec#Close
 *
 * @api
 */
final class ChannelMisuseException extends ConfigurationException
{
    public static function closed(): self
    {
        return new self(AsCode::ChannelClosed, 'The channel is closed: no value can be sent on it.');
    }

    public static function full(int $capacity): self
    {
        return new self(AsCode::ChannelFull, sprintf('The channel buffer is full (%d values) and waiting for room needs a fiber; use trySend() outside one.', $capacity));
    }

    public static function nullSent(): self
    {
        return new self(AsCode::NullSent, 'Null cannot be sent: it is the close signal that receive() returns.');
    }

    /**
     * @param string $operation the channel method, named by this package
     */
    public static function outsideFiber(string $operation): self
    {
        return new self(AsCode::OutsideFiber, sprintf('%s would wait, and waiting needs a fiber: call it from one (a FiberWorker task has one) or use the try variant.', self::quote($operation)));
    }
}
