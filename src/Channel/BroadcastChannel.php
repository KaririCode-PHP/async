<?php

declare(strict_types=1);

namespace KaririCode\Async\Channel;

use KaririCode\Async\Exception\ChannelException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Broadcast channel — every subscriber receives every message.
 *
 * Unlike point-to-point channels, send() delivers the value to ALL
 * registered subscribers. Each subscriber has its own buffered channel
 * so slow consumers don't block the broadcaster.
 *
 * Preconditions: send() hands the value to each subscriber with trySend(): a
 * subscriber whose buffer (subscriberBufferCapacity) is full misses it, and
 * send() returns how many received it — compare with subscriberCount to
 * detect drops. Sending after close() throws ChannelStateException, and null
 * is reserved as the close signal.
 *
 * Thread-safety: one loop; each subscriber receives in its own fiber.
 *
 * References: ADR-002 (CSP-Style Channels for Inter-Coroutine
 * Communication).
 *
 * Example:
 *
 *     use KaririCode\Async\Channel\BroadcastChannel;
 *
 *     $prices = new BroadcastChannel($loop, subscriberBufferCapacity: 64);
 *     $mine = $prices->subscribe();     // a BufferedChannel of its own
 *     $delivered = $prices->send(42.5); // how many subscribers took the value
 *
 * @template TValue
 *
 * @since 4.0.0
 */
final class BroadcastChannel
{
    private bool $closed = false;

    /** @var array<string, BufferedChannel<TValue>> */
    private array $subscribers = [];

    private int $subscriberSequence = 0;

    public function __construct(
        private readonly EventLoop $loop,
        private readonly int $subscriberBufferCapacity = 64,
    ) {}

    /**
     * Subscribes and returns a BufferedChannel that receives all future messages.
     *
     * @return BufferedChannel<TValue>
     */
    public function subscribe(): BufferedChannel
    {
        if ($this->closed) {
            throw ChannelException::closed();
        }

        ++$this->subscriberSequence;
        $id = "subscriber-{$this->subscriberSequence}";

        /** @var BufferedChannel<TValue> $channel */
        $channel = new BufferedChannel($this->loop, $this->subscriberBufferCapacity);
        $this->subscribers[$id] = $channel;

        return $channel;
    }

    /**
     * Unsubscribes a channel. The channel itself is closed.
     *
     * @param BufferedChannel<TValue> $channel
     */
    public function unsubscribe(BufferedChannel $channel): void
    {
        foreach ($this->subscribers as $id => $subscriber) {
            if ($subscriber === $channel) {
                $subscriber->close();
                unset($this->subscribers[$id]);

                return;
            }
        }
    }

    /**
     * Sends a value to ALL subscribers.
     *
     * Uses trySend() to avoid blocking; if a subscriber's buffer is full,
     * the message is dropped for that subscriber (lossy broadcast).
     *
     * @param TValue $value
     *
     * @return int Number of subscribers that received the message.
     */
    public function send(mixed $value): int
    {
        if ($this->closed) {
            throw ChannelException::closed();
        }

        $delivered = 0;

        foreach ($this->subscribers as $id => $channel) {
            if ($channel->isClosed()) {
                unset($this->subscribers[$id]);

                continue;
            }

            if ($channel->trySend($value)) {
                ++$delivered;
            }
        }

        return $delivered;
    }

    public function close(): void
    {
        $this->closed = true;

        foreach ($this->subscribers as $channel) {
            $channel->close();
        }

        $this->subscribers = [];
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored */
    public int $subscriberCount {
        get => \count($this->subscribers);
    }
}
