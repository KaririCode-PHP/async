# SPEC-003: Channel Contract and Implementations

## 1. Scope

Defines the CSP-style channel abstraction for inter-coroutine communication,
the null sentinel protocol, and the three concrete implementations.

## 2. Channel Contract

```php
interface Channel<TValue of non-null>
{
    send(mixed $value): void;        // Blocking (suspends Fiber)
    receive(): mixed;                // Blocking (suspends Fiber)
    trySend(mixed $value): bool;     // Non-blocking
    tryReceive(mixed &$value): bool; // Non-blocking
    close(): void;
    isClosed(): bool;
    isEmpty(): bool;
    count(): int;
}
```

### 2.1 Null Sentinel Protocol (ADR-003)

`receive()` returns `null` ONLY when the channel is both closed AND drained.
`null` MUST NOT be sent as a channel value. The template constraint
`@template TValue of non-null` documents this restriction.

### 2.2 Fiber Requirement

`send()` and `receive()` suspend the calling Fiber when blocked. Calling
from outside a Fiber (main thread) throws `LogicException` for unbuffered
channels, and `ChannelException::bufferFull()` for buffered channels.

## 3. UnbufferedChannel (Rendezvous)

Zero buffer capacity. Every exchange requires both sender and receiver
to be present simultaneously.

| Operation     | Receiver waiting | No receiver     |
|---------------|-----------------|-----------------|
| `send(v)`     | Deliver + resume | Suspend sender  |
| `trySend(v)`  | Deliver + resume | Return false    |

| Operation     | Sender waiting   | No sender       |
|---------------|-----------------|-----------------|
| `receive()`   | Take + resume    | Suspend receiver|
| `tryReceive()` | Take + resume   | Return false    |

### close() behavior
- Wakes all blocked receivers with `null`
- Wakes all blocked senders — they detect `$closed` and throw

## 4. BufferedChannel

Fixed FIFO buffer with configurable capacity (≥ 1).

| Operation     | Buffer not full  | Buffer full      |
|---------------|-----------------|------------------|
| `send(v)`     | Enqueue          | Suspend sender   |
| `trySend(v)`  | Enqueue          | Return false     |

| Operation     | Buffer not empty | Buffer empty     |
|---------------|-----------------|------------------|
| `receive()`   | Dequeue          | Suspend receiver |
| `tryReceive()` | Dequeue         | Return false     |

When a value is dequeued from a full buffer, `wakeBlockedSender()` moves
the oldest blocked sender's value into the buffer and resumes the sender.

### close() behavior
- Wakes all blocked receivers with `null`
- Wakes all blocked senders — they detect `$closed` and throw

## 5. BroadcastChannel

Fan-out to multiple subscribers. Each subscriber receives its own
`BufferedChannel` with configurable capacity (default 64).

```php
$sub1 = $broadcast->subscribe(); // BufferedChannel
$sub2 = $broadcast->subscribe(); // BufferedChannel

$broadcast->send($value); // Delivered to both via trySend()
```

Uses `trySend()` to avoid blocking — if a subscriber's buffer is full,
that message is dropped for that subscriber (lossy broadcast). Returns
the number of subscribers that received the message.

`unsubscribe()` closes the subscriber's channel and removes it.

## 6. ChannelIterator

Adapts any `Channel` for `foreach` consumption:

```php
foreach (new ChannelIterator($channel) as $index => $value) {
    process($value);
}
```

Terminates when `receive()` returns `null` AND `isClosed()` is true.
Must be called from within a Fiber context.
