<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: NullSentException ─────────────────────────────────────
// A null sent on a channel (code 3022).
// ─────────────────────────────────────────────────────────────────────

/**
 * A null sent on a channel: null is the signal that receive() returns once
 * the channel is closed (ADR-003).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3022
 * (AsCode::NullSent). Its private constructor fixes the code; each named
 * constructor states one rule. It implements ChannelMisuseException, so a
 * catch of that name takes it with the other failures of its block.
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
 *     $channel->send(null);   // NullSentException AS_3022
 *
 * References: ADR-003; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NullSentException extends ConfigurationException implements ChannelMisuseException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::NullSent, message: $message);
    }

    public static function reservedForClose(): self
    {
        return new self('Null cannot be sent: it is the close signal that receive() returns.');
    }
}
