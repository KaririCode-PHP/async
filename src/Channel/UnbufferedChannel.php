<?php

declare(strict_types=1);

namespace KaririCode\Async\Channel;

use KaririCode\Async\Contract\Channel;
use KaririCode\Async\Exception\ChannelException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Unbuffered (rendezvous) channel — sender blocks until a receiver is ready
 * and vice versa. Guarantees strict synchronization between producer and
 * consumer on each exchange.
 *
 * The blocking is cooperative: both send() and receive() schedule
 * deferred callbacks on the EventLoop, so other tasks continue to run.
 *
 * Preconditions: send() waits for a receiver and receive() for a sender,
 * both inside a fiber (they throw outside one); trySend() and tryReceive()
 * never suspend. Sending on a closed channel throws, and null is reserved as
 * the close signal.
 *
 * Thread-safety: the fibers of one loop may send and receive concurrently;
 * the partner is resumed through that loop.
 *
 * Side effects: send() and receive() suspend the calling fiber until a
 * partner arrives; the partner is resumed through the event loop, and
 * close() wakes every waiter.
 *
 * References: ADR-002 (CSP-Style Channels for Inter-Coroutine
 * Communication).
 *
 * Example:
 *
 *     use KaririCode\Async\Channel\UnbufferedChannel;
 *     use KaririCode\Async\Worker\WorkerPool;
 *
 *     $handoff = new UnbufferedChannel($loop);
 *     $pool = new WorkerPool($loop);
 *     $pool->submit(static fn () => $handoff->send('ready')); // suspends until someone receives
 *     $pool->submit(static fn () => print $handoff->receive() . "\n");
 *     $loop->run();
 *
 * @template TValue
 *
 * @implements Channel<TValue>
 *
 * @since 4.0.0
 */
final class UnbufferedChannel implements Channel
{
    private bool $closed = false;

    /** @var \SplQueue<array{value: TValue, resume: callable}> Pending senders */
    private \SplQueue $senders;

    /** @var \SplQueue<callable> Pending receivers */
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
        if ($this->closed) {
            throw ChannelException::closed();
        }

        // If a receiver is already waiting, hand off directly
        if (!$this->receivers->isEmpty()) {
            $receiverResume = $this->receivers->dequeue();
            $this->loop->defer(static fn() => $receiverResume($value));

            return;
        }

        // Otherwise, suspend until a receiver arrives
        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw ChannelException::outsideFiber('UnbufferedChannel::send()');
        }

        $this->senders->enqueue([
            'value' => $value,
            'resume' => static fn() => $fiber->resume(),
        ]);

        \Fiber::suspend();

        // Woken by close() rather than by a receiver — channel closed while waiting
        if ($this->isClosed()) {
            throw ChannelException::closed();
        }
    }

    #[\Override]
    public function receive(): mixed
    {
        // If a sender is already waiting, take their value
        if (!$this->senders->isEmpty()) {
            $sender = $this->senders->dequeue();
            $this->loop->defer(static fn() => ($sender['resume'])());

            return $sender['value'];
        }

        // If closed and no pending senders → done
        if ($this->closed) {
            return null;
        }

        // Otherwise, suspend until a sender arrives
        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw ChannelException::outsideFiber('UnbufferedChannel::receive()');
        }

        $received = null;

        $this->receivers->enqueue(static function (mixed $value) use (&$received, $fiber): void {
            $received = $value;
            $fiber->resume();
        });

        \Fiber::suspend();

        return $received;
    }

    #[\Override]
    public function trySend(mixed $value): bool
    {
        if ($this->closed || $this->receivers->isEmpty()) {
            return false;
        }

        $receiverResume = $this->receivers->dequeue();
        $this->loop->defer(static fn() => $receiverResume($value));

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
        $this->loop->defer(static fn() => ($sender['resume'])());

        return true;
    }

    #[\Override]
    public function close(): void
    {
        $this->closed = true;

        // Wake all pending receivers with null (sentinel for "closed")
        while (!$this->receivers->isEmpty()) {
            $receiverResume = $this->receivers->dequeue();
            $this->loop->defer(static fn() => $receiverResume(null));
        }

        // Wake all pending senders — they will detect closed state and throw
        while (!$this->senders->isEmpty()) {
            $sender = $this->senders->dequeue();
            $this->loop->defer(static fn() => ($sender['resume'])());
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
        return 0; // Unbuffered channels have no buffer
    }
}
