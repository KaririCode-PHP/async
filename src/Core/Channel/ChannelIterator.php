<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Channel;

use KaririCode\Async\Contract\Channel;

/**
 * Lets foreach consume a channel: each iteration receives the next value,
 * and iteration ends when the channel is closed and drained.
 *
 * Preconditions: iterate inside a fiber whenever a receive may wait — the
 * channel throws 3023 otherwise; the keys count from 0.
 *
 * Thread-safety: one loop; iterate from one fiber.
 *
 * Side effects: each step calls receive(), which may suspend the calling
 * fiber.
 *
 * Example:
 *
 *     use KaririCode\Async\Core\Channel\ChannelIterator;
 *
 *     // inside a fiber, a FiberWorker task say
 *     foreach (new ChannelIterator($jobs) as $job) {
 *         handle($job);
 *     }
 *
 * References: ADR-002 (CSP-Style Channels); ADR-003 (Null Sentinel
 * Protocol).
 *
 * @see https://www.php.net/manual/en/class.iteratoraggregate.php
 *
 * @template TValue Never null: null signals a closed channel (ADR-003)
 *
 * @implements \IteratorAggregate<int, TValue>
 *
 * @since 4.0.0
 *
 * @api
 */
final class ChannelIterator implements \IteratorAggregate
{
    /**
     * @param Channel<TValue> $channel
     */
    public function __construct(
        private readonly Channel $channel,
    ) {}

    /**
     * @return \Generator<int, TValue>
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        while (true) {
            $value = $this->channel->receive();

            // null + closed = done
            if ($value === null && $this->channel->isClosed()) {
                return;
            }

            /** @var TValue $value null only signals closure (ADR-003) */
            yield $value; // keyed 0, 1, 2… by the generator
        }
    }
}
