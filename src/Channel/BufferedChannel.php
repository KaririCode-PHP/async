<?php

declare(strict_types=1);

namespace KaririCode\Async\Channel;

use KaririCode\Async\Contract\Channel;
use KaririCode\Async\Exception\ChannelException;
use KaririCode\EventLoop\Contract\EventLoop;

/**
 * Buffered channel with fixed capacity.
 *
 * send() succeeds immediately while the buffer has room. When full,
 * the sender suspends until a receiver drains a slot (backpressure).
 * receive() succeeds immediately while the buffer has items.
 *
 * Preconditions: capacity is at least 1 (ChannelMisuseException otherwise).
 * send() and receive() must run inside a fiber — outside one they throw —
 * while trySend() and tryReceive() never suspend. Sending on a closed
 * channel throws, and receive() returns null once it is closed and drained,
 * so never send null.
 *
 * Thread-safety: the fibers of one loop may send and receive concurrently;
 * waiting fibers are resumed through that loop.
 *
 * Side effects: send() suspends the calling fiber while the buffer is full
 * and receive() while it is empty; waiting fibers are resumed through the
 * event loop, and close() wakes them all.
 *
 * References: ADR-002 (CSP-Style Channels for Inter-Coroutine
 * Communication).
 *
 * Example:
 *
 *     use KaririCode\Async\Channel\BufferedChannel;
 *
 *     $jobs = new BufferedChannel($loop, capacity: 100);
 *     $accepted = $jobs->trySend('resize:42'); // false when full; never suspends
 *     if ($jobs->tryReceive($next)) {
 *         process($next);
 *     }
 *     // inside a fiber (a WorkerPool task, say), send() and receive() suspend instead
 *
 * @template TValue
 *
 * @implements Channel<TValue>
 *
 * @since 4.0.0
 */
final class BufferedChannel implements Channel
{
    private bool $closed = false;

    /** @var \SplQueue<TValue> */
    private \SplQueue $buffer;

    /** @var \SplQueue<array{value: TValue, resume: callable}> Blocked senders */
    private \SplQueue $blockedSenders;

    /** @var \SplQueue<callable> Blocked receivers */
    private \SplQueue $blockedReceivers;

    public function __construct(
        private readonly EventLoop $loop,
        public readonly int $capacity,
    ) {
        if ($capacity < 1) {
            throw ChannelException::invalidCapacity($capacity);
        }

        $this->buffer = new \SplQueue();
        $this->blockedSenders = new \SplQueue();
        $this->blockedReceivers = new \SplQueue();
    }

    #[\Override]
    public function send(mixed $value): void
    {
        if ($this->closed) {
            throw ChannelException::closed();
        }

        // If receivers are waiting, deliver directly
        if (!$this->blockedReceivers->isEmpty()) {
            $receiverResume = $this->blockedReceivers->dequeue();
            $this->loop->defer(static fn() => $receiverResume($value));

            return;
        }

        // If buffer has room, enqueue
        if ($this->buffer->count() < $this->capacity) {
            $this->buffer->enqueue($value);

            return;
        }

        // Buffer full — suspend sender
        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw ChannelException::bufferFull($this->capacity);
        }

        $this->blockedSenders->enqueue([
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
        // Drain from buffer first
        if (!$this->buffer->isEmpty()) {
            $value = $this->buffer->dequeue();
            $this->wakeBlockedSender();

            return $value;
        }

        // If blocked senders waiting (only possible when buffer was full + drained to 0)
        if (!$this->blockedSenders->isEmpty()) {
            $sender = $this->blockedSenders->dequeue();
            $this->loop->defer(static fn() => ($sender['resume'])());

            return $sender['value'];
        }

        // Closed + empty → done
        if ($this->closed) {
            return null;
        }

        // Suspend receiver
        $fiber = \Fiber::getCurrent();

        if ($fiber === null) {
            throw ChannelException::outsideFiber('BufferedChannel::receive()');
        }

        $received = null;

        $this->blockedReceivers->enqueue(static function (mixed $value) use (&$received, $fiber): void {
            $received = $value;
            $fiber->resume();
        });

        \Fiber::suspend();

        return $received;
    }

    #[\Override]
    public function trySend(mixed $value): bool
    {
        if ($this->closed) {
            return false;
        }

        if (!$this->blockedReceivers->isEmpty()) {
            $receiverResume = $this->blockedReceivers->dequeue();
            $this->loop->defer(static fn() => $receiverResume($value));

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
        if (!$this->buffer->isEmpty()) {
            $value = $this->buffer->dequeue();
            $this->wakeBlockedSender();

            return true;
        }

        if (!$this->blockedSenders->isEmpty()) {
            $sender = $this->blockedSenders->dequeue();
            $value = $sender['value'];
            $this->loop->defer(static fn() => ($sender['resume'])());

            return true;
        }

        return false;
    }

    #[\Override]
    public function close(): void
    {
        $this->closed = true;

        // Wake all blocked receivers
        while (!$this->blockedReceivers->isEmpty()) {
            $receiverResume = $this->blockedReceivers->dequeue();
            $this->loop->defer(static fn() => $receiverResume(null));
        }

        // Wake all blocked senders (they'll see closed state)
        while (!$this->blockedSenders->isEmpty()) {
            $sender = $this->blockedSenders->dequeue();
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
        return $this->buffer->isEmpty() && $this->blockedSenders->isEmpty();
    }

    #[\Override]
    public function count(): int
    {
        return $this->buffer->count();
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function wakeBlockedSender(): void
    {
        if ($this->blockedSenders->isEmpty()) {
            return;
        }

        $sender = $this->blockedSenders->dequeue();
        $this->buffer->enqueue($sender['value']);
        $this->loop->defer(static fn() => ($sender['resume'])());
    }
}
