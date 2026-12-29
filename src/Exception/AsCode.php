<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/async: block 3000–3049 of the ecosystem
 * registry under the prefix AS, so a log line that starts with `[AS_3020]`
 * names this package and one failure. The layout follows the modules:
 *
 *     3000–3009  configuration and integrations
 *     3010–3019  promises
 *     3020–3029  channels
 *     3030–3039  workers
 *     3040–3049  scheduling
 *
 * Preconditions: a code is stable API (registry rule 4). A case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BufferedChannel;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\ChannelClosedException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $channel = new BufferedChannel(LoopFactory::create(), capacity: 1);
 * $channel->close();
 *
 * try {
 *     $channel->send('late');
 * } catch (ChannelClosedException $refused) {
 *     assert($refused->errorCode === AsCode::ChannelClosed);
 * }
 * assert(isset($refused));
 * assert(AsCode::prefix() === 'AS' && AsCode::ChannelClosed->value === 3020);
 * ```
 *
 * References: KaririCode Spec V4.3.3 §8.4; kariricode/exception ErrorCode
 * and CODE-BLOCKS.md; ADR-005.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum AsCode: int implements ErrorCode
{
    case InvalidConfiguration = 3002;

    case ResolvedWithItself = 3012;
    case AllRejected = 3014;
    case WaitWithoutLoop = 3015;
    case NothingToAwait = 3016;

    case ChannelClosed = 3020;
    case ChannelFull = 3021;
    case NullSent = 3022;
    case OutsideFiber = 3023;
    case InvalidCapacity = 3024;

    case WorkerAtCapacity = 3030;
    case WorkerStopped = 3032;

    case InvalidCronExpression = 3040;

    #[\Override]
    public static function prefix(): string
    {
        return 'AS';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(3000, 3049);
    }
}
