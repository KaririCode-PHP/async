<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: WaitWithoutLoopException ──────────────────────────────
// A pending promise waited for without a loop (code 3015).
// ─────────────────────────────────────────────────────────────────────

/**
 * wait() on a pending promise that has no event loop: nothing could settle
 * it while the caller blocks.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3015
 * (AsCode::WaitWithoutLoop). Its private constructor fixes the code; each
 * named constructor states one rule. It implements PromiseMisuseException,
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
 * use KaririCode\Async\Core\Deferred;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\WaitWithoutLoopException;
 *
 * try {
 *     (new Deferred())->promise->wait();   // no loop, so nothing could settle it
 * } catch (WaitWithoutLoopException $refused) {
 *     assert($refused->errorCode === AsCode::WaitWithoutLoop);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-001; ADR-006; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class WaitWithoutLoopException extends ConfigurationException implements PromiseMisuseException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::WaitWithoutLoop, message: $message);
    }

    public static function pending(): self
    {
        return new self('A pending promise without an event loop cannot be waited for: nothing could settle it.');
    }
}
