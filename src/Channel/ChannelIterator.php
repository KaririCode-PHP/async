<?php

declare(strict_types=1);

namespace KaririCode\Async\Channel;

use KaririCode\Async\Contract\Channel;

/**
 * Iterator adapter for channels, enabling foreach consumption.
 *
 * Iterates until the channel is closed and drained (receive() returns null).
 * Must be used from within a Fiber context.
 *
 * Relies on the null sentinel protocol (ADR-003): receive() returns null
 * only when closed + drained. Sending null through the channel will cause
 * premature iteration termination.
 *
 * Usage:
 *   foreach (new ChannelIterator($channel) as $index => $value) {
 *       process($value);
 *   }
 *
 * References: ADR-002 (CSP-Style Channels for Inter-Coroutine
 * Communication).
 *
 * @template TValue Never null: null signals a closed channel (ADR-003)
 *
 * @implements \IteratorAggregate<int, TValue>
 *
 * @since 4.0.0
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
        $index = 0;

        while (true) {
            $value = $this->channel->receive();

            // null + closed = done
            if ($value === null && $this->channel->isClosed()) {
                return;
            }

            /** @var TValue $value null only signals closure (ADR-003) */
            yield $index => $value;
            ++$index;
        }
    }
}
