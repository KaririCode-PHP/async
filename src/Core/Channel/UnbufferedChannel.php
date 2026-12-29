<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Channel;

use KaririCode\Async\Contract\Channel;
use KaririCode\Async\Exception\ChannelClosedException;
use KaririCode\Async\Exception\NullSentException;
use KaririCode\Async\Exception\OutsideFiberException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * A rendezvous channel: send() waits (in a fiber) until a receiver takes
 * the value, and receive() until a sender brings one, so every exchange
 * synchronises the two parties. The waiting is cooperative: other fibers
 * and callbacks run meanwhile.
 *
 * Preconditions: the rules of the Channel contract apply: no null, waits
 * need a fiber, no send after close(). trySend() succeeds only when a
 * receiver is already waiting, tryReceive() only when a sender is.
 *
 * Thread-safety: the fibers of one loop may send and receive concurrently;
 * the partner is resumed through that loop.
 *
 * Side effects: send() and receive() suspend the calling fiber until a
 * partner arrives; the partner is resumed by a deferred callback on the
 * loop, and close() wakes every waiting fiber.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Channel\UnbufferedChannel;
 * use KaririCode\Async\Core\Worker\WorkerPool;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * $loop = LoopFactory::create();
 * $handoff = new UnbufferedChannel($loop);
 * $pool = new WorkerPool($loop);
 *
 * $pool->submit(static fn () => $handoff->send('ready'));   // waits until someone receives
 * $received = $pool->submit(static fn (): mixed => $handoff->receive())->wait();
 *
 * assert($received === 'ready');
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
final class UnbufferedChannel implements Channel
{
    private bool $closed = false;

    /**
     * Senders waiting for a receiver, each with its value. wake(true): the
     * value was taken; wake(false): the channel closed first.
     *
     * @var \SplQueue<array{value: TValue, wake: \Closure(bool): void}>
     */
    private \SplQueue $senders;

    /** @var \SplQueue<\Closure(TValue|null): void> Receivers waiting for a value, or null at close() */
    private \SplQueue $receivers;

    public function __construct(
        private readonly EventLoop $loop,
    ) {
        $this->senders = new \SplQueue();
        $this->receivers = new \SplQueue();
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
            throw OutsideFiberException::wouldWait('UnbufferedChannel::send()');
        }

        $this->senders->enqueue([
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
            throw OutsideFiberException::wouldWait('UnbufferedChannel::receive()');
        }

        $this->receivers->enqueue(static function (mixed $value) use ($fiber): void {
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

        if ($this->closed || $this->receivers->isEmpty()) {
            return false;
        }

        $receiver = $this->receivers->dequeue();
        $this->loop->defer(static fn() => $receiver($value));

        return true;
    }

    #[\Override]
    public function tryReceive(mixed &$value): bool
    {
        if ($this->senders->isEmpty()) {
            return false;
        }

        $sender = $this->senders->dequeue();
        $value = $sender['value'];
        $this->loop->defer(static fn() => ($sender['wake'])(true));

        return true;
    }

    #[\Override]
    public function close(): void
    {
        $this->closed = true;

        while (!$this->receivers->isEmpty()) {
            $receiver = $this->receivers->dequeue();
            $this->loop->defer(static fn() => $receiver(null));
        }

        while (!$this->senders->isEmpty()) {
            $sender = $this->senders->dequeue();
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
        return $this->senders->isEmpty();
    }

    #[\Override]
    public function count(): int
    {
        return 0;
    }
}
