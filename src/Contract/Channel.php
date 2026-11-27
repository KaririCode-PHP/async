<?php

declare(strict_types=1);

namespace KaririCode\Async\Contract;

/**
 * CSP-style channel for inter-coroutine communication.
 *
 * Channels provide a type-safe, backpressure-aware conduit for passing
 * values between concurrent tasks. Inspired by Go channels and
 * Kotlin's Channel API.
 *
 * Semantics:
 *   - send() blocks (suspends the fiber) when the buffer is full.
 *   - receive() blocks when the buffer is empty.
 *   - close() signals no more values will be sent.
 *   - Iteration via ChannelIterator until closed + drained.
 *
 * Null sentinel protocol (ADR-003):
 *   receive() returns null ONLY when the channel is closed AND drained.
 *   Therefore, null MUST NOT be sent as a channel value — it is reserved
 *   as the close signal. Sending null through a channel is undefined
 *   behavior and will break ChannelIterator termination detection.
 *
 * Preconditions: null is reserved: receive() returns it only once the
 * channel is closed and drained, so never send null. The blocking send() and
 * receive() need a fiber, and sending after close() throws.
 *
 * Thread-safety: one loop: its fibers may send and receive concurrently.
 *
 * Side effects: send() and receive() may suspend the calling fiber; close()
 * wakes the fibers waiting on the channel.
 *
 * Example:
 *
 *     // null is reserved as the close signal: send real values only
 *     $channel->send($order);
 *     $channel->close();
 *     while (($order = $channel->receive()) !== null) { // null once closed and drained
 *         ship($order);
 *     }
 *
 * @template TValue Never null: null signals a closed channel (ADR-003)
 *
 * @since 4.0.0
 */
interface Channel extends \Countable
{
    /**
     * Sends a value into the channel.
     *
     * Suspends the calling fiber if the buffer is full (backpressure).
     * Throws if the channel is closed.
     *
     * @param TValue $value
     *
     * @throws \KaririCode\Async\Exception\ChannelException If closed.
     */
    public function send(mixed $value): void;

    /**
     * Receives a value from the channel.
     *
     * Suspends the calling fiber if the buffer is empty.
     * Returns null when the channel is closed and drained.
     *
     * @return TValue|null Null only when closed and empty.
     */
    public function receive(): mixed;

    /**
     * Tries to send without blocking.
     *
     * @param TValue $value
     *
     * @return bool True if sent, false if buffer is full or channel is closed.
     */
    public function trySend(mixed $value): bool;

    /**
     * Tries to receive without blocking.
     *
     * @param TValue|null $value Populated on success.
     *
     * @return bool True if a value was received.
     */
    public function tryReceive(mixed &$value): bool;

    public function close(): void;

    public function isClosed(): bool;

    public function isEmpty(): bool;

    #[\Override]
    public function count(): int;
}
