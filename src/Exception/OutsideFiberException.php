<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: OutsideFiberException ─────────────────────────────────
// A wait outside a fiber (code 3023).
// ─────────────────────────────────────────────────────────────────────

/**
 * A channel operation that would wait, called outside a fiber: a fiber can
 * wait, the main program cannot.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3023
 * (AsCode::OutsideFiber). Its private constructor fixes the code; each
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
 * use KaririCode\Async\Exception\OutsideFiberException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new BufferedChannel(LoopFactory::create(), capacity: 1);
 *
 * try {
 *     $channel->receive();   // nothing to take, and no fiber to wait in
 * } catch (OutsideFiberException $refused) {
 *     assert($refused->operation === 'BufferedChannel::receive()');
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
final class OutsideFiberException extends ConfigurationException implements ChannelMisuseException
{
    /** The channel method, as this package names it, such as BufferedChannel::receive(). */
    public private(set) string $operation = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::OutsideFiber, message: $message);
    }

    public static function wouldWait(string $operation): self
    {
        $failure = new self(self::quote($operation) . ' would wait, and waiting needs a fiber: call it from one (a FiberWorker task has one) or use the try variant.');
        $failure->operation = $operation;

        return $failure;
    }
}
