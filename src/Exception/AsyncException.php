<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

/**
 * Marks every exception kariricode/async throws, so a caller can catch the
 * package's failures in one clause and read their code: a promise, a
 * channel or a worker used against its rules, the package configured
 * wrong, every promise of an aggregation rejected, a worker at its limit.
 *
 * Preconditions: implemented only by this package's exceptions; each
 * carries an AsCode.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BufferedChannel;
 * use KaririCode\Async\Exception\AsyncException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new BufferedChannel(LoopFactory::create(), capacity: 1);
 *
 * try {
 *     $channel->send(null);
 * } catch (AsyncException $refused) {
 *     assert(str_starts_with($refused->getMessage(), '[AS_3022]'));
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @since 6.0.0
 *
 * @api
 */
interface AsyncException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
