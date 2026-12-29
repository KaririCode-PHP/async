<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: ResolvedWithItselfException ───────────────────────────
// A promise resolved with itself (code 3012).
// ─────────────────────────────────────────────────────────────────────

/**
 * A promise resolved with itself, which could never settle; the promise
 * rejects with this failure, as Promises/A+ §2.3.1 asks.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3012
 * (AsCode::ResolvedWithItself). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * PromiseMisuseException, so a catch of that name takes it with the other
 * failures of its block.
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
 * use KaririCode\Async\Exception\ResolvedWithItselfException;
 *
 * $deferred = new Deferred();
 * $deferred->resolve($deferred->promise);
 *
 * try {
 *     $deferred->promise->wait();
 * } catch (ResolvedWithItselfException $refused) {
 *     assert($refused->errorCode === AsCode::ResolvedWithItself);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class ResolvedWithItselfException extends ConfigurationException implements PromiseMisuseException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::ResolvedWithItself, message: $message);
    }

    public static function sameObject(): self
    {
        return new self('A promise cannot be resolved with itself.');
    }
}
