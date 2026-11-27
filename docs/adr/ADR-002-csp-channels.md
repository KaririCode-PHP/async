# ADR-002: CSP-Style Channels for Inter-Coroutine Communication

## Status: Accepted
## Date: 2026-03-01

## Context

Concurrent coroutines need a communication primitive for passing values
between producers and consumers. Three approaches were evaluated:

1. **Shared mutable state** — race conditions, requires explicit locking.
2. **Event emitters** — no backpressure, unbounded memory growth.
3. **CSP channels** — typed conduits with backpressure, proven in Go/Kotlin.

## Decision

Implement Go/Kotlin-inspired channels with three variants:

| Variant             | Semantics                                        |
|---------------------|--------------------------------------------------|
| `UnbufferedChannel` | Strict rendezvous — sender blocks until receiver |
| `BufferedChannel`   | FIFO buffer with configurable capacity           |
| `BroadcastChannel`  | Fan-out to all subscribers (lossy on overflow)   |

### Blocking model

All blocking is cooperative via `Fiber::suspend()`. When a sender/receiver
cannot proceed, the calling Fiber suspends and an entry is queued. The
counterpart (receiver/sender) resumes the suspended Fiber via
`EventLoop::defer()` to maintain fair scheduling.

### Non-blocking alternatives

`trySend()` and `tryReceive()` never suspend. They return `bool` indicating
success, and work from any context (Fiber or main thread).

### BroadcastChannel design

Each subscriber gets its own `BufferedChannel`. `send()` fans out via
`trySend()` — if a subscriber's buffer is full, that message is dropped
for that subscriber. This prevents one slow consumer from blocking all
others (lossy broadcast).

## Consequences

### Positive
- Backpressure prevents unbounded memory growth
- Fiber-based suspension is invisible to application code
- `foreach (new ChannelIterator($ch) as $v)` provides clean consumption
- Non-blocking variants enable polling patterns

### Negative
- Channels require Fiber context for send()/receive() blocking
- BroadcastChannel may drop messages to slow subscribers
- `null` is reserved as close sentinel (see ADR-003)

### ARFA 1.3
- P2 (Reactive Flow): channels compose as typed streams
- P3 (Adaptive): BufferedChannel adapts throughput via backpressure
