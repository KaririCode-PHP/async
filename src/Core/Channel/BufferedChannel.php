<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Channel;

use KaririCode\Async\Contract\Channel;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\ChannelFullException;
use KaririCode\Async\Exception\InvalidCapacityException;
use KaririCode\Async\Exception\InvalidConfigurationException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * A channel with a buffer of fixed capacity: send() returns at once while
 * the buffer has room and waits (in a fiber) while it is full, which is the
 * backpressure; receive() takes from the buffer and waits while it is
 * empty. Values buffered before close() can still be received.
 *
 * Preconditions: capacity is at least 1 (InvalidConfigurationException
 * 3024). The rules of the Channel contract apply: no null, waits need a
 * fiber, no send after close().
 *
 * Thread-safety: the fibers of one loop may send and receive concurrently;
 * waiting fibers are resumed through that loop.
 *
 * Side effects: send() suspends the calling fiber while the buffer is full
 * and receive() while it is empty; a waiting fiber is resumed by a deferred
 * callback on the loop, and close() wakes them all.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\BufferedChannel;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $jobs = new BufferedChannel(LoopFactory::create(), capacity: 1);
 *
 * assert($jobs->trySend('resize:42'));
 * assert(!$jobs->trySend('resize:43'));   // full: trySend() never waits
 *
 * $next = null;
 * assert($jobs->tryReceive($next) && $next === 'resize:42');
 * ```
 *
 * References: ADR-002 (CSP-Style Channels); ADR-003 (Null Sentinel
 * Protocol); Go, "Channel types".
 *
 * @see https://go.dev/ref/spec#Channel_types
 *
 * @template TValue
 *
 * @implements Channel<TValue>
 *
 * @since 4.0.0
 *
 * @api
 */
final class BufferedChannel implements Channel
{
    private bool $closed = false;

    /** @var \SplQueue<TValue> */
    private \SplQueue $buffer;

    /**
     * Senders waiting for room, each with the value it brought; the buffer is
     * full whenever one waits. wake(true): the value was taken; wake(false):
     * the channel closed first.
     *
     * @var \SplQueue<array{value: TValue, wake: \Closure(bool): void}>
     */
    private \SplQueue $blockedSenders;

    /** @var \SplQueue<\Closure(TValue|null): void> Receivers waiting for a value, or null at close() */
    private \SplQueue $blockedReceivers;

    public function __construct(
        private readonly EventLoop $loop,
        public readonly int $capacity,
    ) {
        if ($capacity < 1) {
            throw InvalidCapacityException::belowOne($capacity);
        }

        $this->buffer = new \SplQueue();
        $this->blockedSenders = new \SplQueue();
        $this->blockedReceivers = new \SplQueue();
    }

    #[\Override]
    public function send(mixed $value): void
    {
        if ($this->trySend($value)) {
            return;
        }

        if ($this->closed) {
            throw ChannelClosedException::onSend();
        }

        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw ChannelFullException::withoutFiber($this->capacity);
        }

        $this->blockedSenders->enqueue([
            'value' => $value,
            'wake' => static function (bool $taken) use ($fiber): void {
                $fiber->resume($taken);
            },
        ]);

        if (\Fiber::suspend() !== true) {
            throw ChannelClosedException::whileSending(); // the value was not taken
        }
    }

    #[\Override]
    public function receive(): mixed
    {
        if ($this->tryReceive($value)) {
            return $value;
        }

        if ($this->closed) {
            return null;
        }

        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw OutsideFiberException::wouldWait('BufferedChannel::receive()');
        }

        $this->blockedReceivers->enqueue(static function (mixed $value) use ($fiber): void {
            $fiber->resume($value);
        });

        /** @var TValue|null the analysers cannot follow a value through Fiber::suspend(): resume() hands over a TValue, or null at close() (E-077). */
        return \Fiber::suspend();
    }

    #[\Override]
    public function trySend(mixed $value): bool
    {
        if ($value === null) {
            throw NullSentException::reservedForClose();
        }

        if ($this->closed) {
            return false;
        }

        if (!$this->blockedReceivers->isEmpty()) {
            $receiver = $this->blockedReceivers->dequeue();
            $this->loop->defer(static fn() => $receiver($value));

            return true;
        }

        if ($this->buffer->count() < $this->capacity) {
            $this->buffer->enqueue($value);

            return true;
        }

        return false;
    }

    #[\Override]
    public function tryReceive(mixed &$value): bool
    {
        if ($this->buffer->isEmpty()) {
            return false;
        }

        $value = $this->buffer->dequeue();

        // A slot is free: the longest-waiting sender's value takes it
        if (!$this->blockedSenders->isEmpty()) {
            $sender = $this->blockedSenders->dequeue();
            $this->buffer->enqueue($sender['value']);
            $this->loop->defer(static fn() => ($sender['wake'])(true));
        }

        return true;
    }

    #[\Override]
    public function close(): void
    {
        $this->closed = true;

        while (!$this->blockedReceivers->isEmpty()) {
            $receiver = $this->blockedReceivers->dequeue();
            $this->loop->defer(static fn() => $receiver(null));
        }

        while (!$this->blockedSenders->isEmpty()) {
            $sender = $this->blockedSenders->dequeue();
            $this->loop->defer(static fn() => ($sender['wake'])(false));
        }
    }

    #[\Override]
    public function isClosed(): bool
    {
        return $this->closed;
    }

    #[\Override]
    public function isEmpty(): bool
    {
        return $this->buffer->isEmpty();
    }

    #[\Override]
    public function count(): int
    {
        return $this->buffer->count();
    }
}
