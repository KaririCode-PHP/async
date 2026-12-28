<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: NothingToAwaitException ───────────────────────────────
// An aggregation of no promise (code 3016).
// ─────────────────────────────────────────────────────────────────────

/**
 * PromiseAggregator::any() called with no promise, which could neither
 * fulfil nor reject.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3016
 * (AsCode::NothingToAwait). Its private constructor fixes the code; each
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
 * use KaririCode\Async\Core\PromiseAggregator;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\NothingToAwaitException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 *
 * try {
 *     (new PromiseAggregator($loop))->any([])->wait();
 * } catch (NothingToAwaitException $refused) {
 *     assert($refused->errorCode === AsCode::NothingToAwait);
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
final class NothingToAwaitException extends ConfigurationException implements PromiseMisuseException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::NothingToAwait, message: $message);
    }

    public static function forAny(): self
    {
        return new self('PromiseAggregator::any() needs at least one promise.');
    }
}
