<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: ChannelFullException ──────────────────────────────────
// A send that would wait on a full buffer outside a fiber (code 3021).
// ─────────────────────────────────────────────────────────────────────

/**
 * A send on a full buffered channel outside a fiber: waiting for room
 * needs one, and trySend() does not wait.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3021
 * (AsCode::ChannelFull). Its private constructor fixes the code; each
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
 * use KaririCode\Async\Exception\ChannelFullException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new BufferedChannel(LoopFactory::create(), capacity: 1);
 * $channel->send('first');
 *
 * try {
 *     $channel->send('second');   // outside a fiber, there is nothing to wait in
 * } catch (ChannelFullException $refused) {
 *     assert($refused->capacity === 1);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class ChannelFullException extends ConfigurationException implements ChannelMisuseException
{
    /** The capacity of the buffer. */
    public private(set) int $capacity = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::ChannelFull, message: $message);
    }

    public static function withoutFiber(int $capacity): self
    {
        $failure = new self('The channel buffer is full (' . $capacity . ' values) and waiting for room needs a fiber; use trySend() outside one.');
        $failure->capacity = $capacity;

        return $failure;
    }
}
