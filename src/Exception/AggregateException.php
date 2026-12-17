<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * Every promise given to PromiseAggregator::any() was rejected; the
 * reasons, one per promise in input order, travel with it. The analogue of
 * JavaScript's AggregateError.
 *
 * ARFA 1.3: P5. Spec V4.3.3: final, a kariricode/contract Runtime failure,
 * built by a named constructor; the first reason is chained as previous.
 *
 * Preconditions: at least one reason.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $aggregator->any([$primary, $replica])->catch(static function (AggregateException $e): void {
 *         foreach ($e->reasons as $reason) {
 *             error_log($reason->getMessage());
 *         }
 *     });
 *
 * References: KaririCode Spec V4.3.3 §8.4; ECMAScript AggregateError;
 * ADR-005.
 *
 * @see https://tc39.es/ecma262/#sec-aggregate-error-objects
 *
 * @api
 */
final class AggregateException extends RuntimeException
{
    /**
     * @param non-empty-list<\Throwable> $reasons
     */
    private function __construct(public readonly array $reasons)
    {
        parent::__construct(
            errorCode: AsCode::AllRejected,
            message: sprintf('All %d promise(s) were rejected; the reasons are in $reasons, the first is chained.', \count($reasons)),
            previous: $reasons[0],
        );
    }

    /**
     * @param non-empty-list<\Throwable> $reasons one per rejected promise, in input order
     */
    public static function allRejected(array $reasons): self
    {
        return new self($reasons);
    }
}
