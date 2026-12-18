<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidCapacityException ──────────────────────────────
// A buffered channel with no room (code 3024).
// ─────────────────────────────────────────────────────────────────────

/**
 * A buffered channel asked to hold fewer than one value. The message
 * states the rule; the capacity given is typed data.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3024
 * (AsCode::InvalidCapacity). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * InvalidConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 *     new BufferedChannel(0);   // InvalidCapacityException AS_3024
 *
 * References: ADR-002; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidCapacityException extends ConfigurationException implements InvalidConfigurationException
{
    /** The capacity given. */
    public private(set) int $capacity = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::InvalidCapacity, message: $message);
    }

    public static function belowOne(int $capacity): self
    {
        $failure = new self('A buffered channel holds at least 1 value.');
        $failure->capacity = $capacity;

        return $failure;
    }
}
