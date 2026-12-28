<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: ChannelClosedException ────────────────────────────────
// A closed channel asked to take a value or a subscriber (code 3020).
// ─────────────────────────────────────────────────────────────────────

/**
 * A value sent on a closed channel, a sender still waiting when the
 * channel closed, or a subscriber to a closed broadcast channel. As in Go,
 * a bug in the protocol between the parties, not a condition to retry.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3020
 * (AsCode::ChannelClosed). Its private constructor fixes the code; each
 * named constructor states one rule. It implements ChannelMisuseException,
 * so a catch of that name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BufferedChannel;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\ChannelClosedException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new BufferedChannel(LoopFactory::create(), capacity: 1);
 * $channel->close();
 *
 * try {
 *     $channel->send('late');
 * } catch (ChannelClosedException $refused) {
 *     assert($refused->errorCode === AsCode::ChannelClosed);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002; ADR-003; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-011.
 *
 * @see https://go.dev/ref/spec#Close
 *
 * @api
 */
final class ChannelClosedException extends ConfigurationException implements ChannelMisuseException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::ChannelClosed, message: $message);
    }

    public static function onSend(): self
    {
        return new self('The channel is closed: no value can be sent on it.');
    }

    public static function whileSending(): self
    {
        return new self('The channel closed while the send waited: the value was not taken.');
    }

    public static function onSubscribe(): self
    {
        return new self('The broadcast channel is closed: it takes no new subscriber.');
    }
}
