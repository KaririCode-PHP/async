<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * Every promise given to PromiseAggregator::any() was rejected; the
 * reasons, one per promise in input order, travel with it. The analogue of
 * JavaScript's AggregateError.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Runtime failure, code AS_3014
 * (AsCode::AllRejected). Its private constructor fixes the code; its
 * named constructor states the rule, and the first reason is chained as
 * previous.
 *
 * Preconditions: at least one reason.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Promise;
 * use KaririCode\Async\Core\PromiseAggregator;
 * use KaririCode\Async\Exception\AggregateException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $quotes = (new PromiseAggregator($loop))->any([
 *     Promise::rejected(new RuntimeException('primary down'), $loop),
 *     Promise::rejected(new RuntimeException('replica down'), $loop),
 * ]);
 *
 * try {
 *     $quotes->wait();
 * } catch (AggregateException $refused) {
 *     assert($refused->reasons[1]->getMessage() === 'replica down');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ECMAScript
 * AggregateError; ADR-005, ADR-011.
 *
 * @see https://tc39.es/ecma262/#sec-aggregate-error-objects
 *
 * @api
 */
final class AggregateException extends RuntimeException implements AsyncException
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
