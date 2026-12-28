<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Channel;

use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Fans every value out to all subscribers, each with a BufferedChannel of
 * its own, so a slow subscriber never holds up the sender: when its buffer
 * is full it misses the value (a lossy broadcast).
 *
 * Preconditions: send() returns how many subscribers took the value —
 * compare with subscriberCount to detect drops; null is refused (3022);
 * send() and subscribe() after close() throw 3020. A closed subscriber is
 * dropped at the next send(); one that is only forgotten stays, so close or
 * unsubscribe it.
 *
 * Thread-safety: one loop; each subscriber receives in its own fiber.
 *
 * Side effects: send() offers the value to every subscriber with trySend(),
 * which may resume a fiber waiting on one; close() closes every subscriber.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BroadcastChannel;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $prices = new BroadcastChannel(LoopFactory::create(), subscriberBufferCapacity: 1);
 * $screen = $prices->subscribe();
 *
 * assert($prices->send(42.5) === 1);
 * assert($prices->send(43.0) === 0);   // its buffer is full: the value is dropped for it
 * assert($screen->receive() === 42.5);
 * ```
 *
 * References: ADR-002 (CSP-Style Channels); ADR-003 (Null Sentinel
 * Protocol).
 *
 * @see https://go.dev/ref/spec#Channel_types
 *
 * @template TValue
 *
 * @since 4.0.0
 *
 * @api
 */
final class BroadcastChannel
{
    private bool $closed = false;

    /** @var array<int, BufferedChannel<TValue>> keyed by spl_object_id(): a listed subscriber is alive, so no other object shares its id */
    private array $subscribers = [];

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
            throw ChannelClosedException::onSubscribe();
        }

        /** @var BufferedChannel<TValue> $channel PHP gives `new` no template argument, and no constructor argument names it (E-077). */
        $channel = new BufferedChannel($this->loop, $this->subscriberBufferCapacity);
        $this->subscribers[spl_object_id($channel)] = $channel;

        return $channel;
    }

    /**
     * Unsubscribes a channel and closes it; a channel that is not a
     * subscriber is left alone.
     *
     * @param BufferedChannel<TValue> $channel
     */
    public function unsubscribe(BufferedChannel $channel): void
    {
        $id = spl_object_id($channel);

        if (isset($this->subscribers[$id])) {
            unset($this->subscribers[$id]);
            $channel->close();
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
        if ($value === null) {
            throw NullSentException::reservedForClose(); // before any subscriber gets it
        }

        if ($this->closed) {
            throw ChannelClosedException::onSend();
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

    /** @psalm-suppress PropertyNotSetInConstructor virtual: computed by its get hook, nothing is stored; Psalm 6 reads a virtual hooked property as one the constructor must set (E-077) */
    public int $subscriberCount {
        get => \count($this->subscribers);
    }
}
