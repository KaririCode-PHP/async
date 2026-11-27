# ADR-002 — CSP-Style Channels

**Status:** Accepted (amended 2026-11-27)
**Date:** 2026-03-01

## Context

Concurrent fibers need to pass values with backpressure; shared state needs
locks and event emitters have no backpressure. Go and Kotlin channels are
the model. The 4.2 review's channels decided whether a waiting sender had
delivered by checking `isClosed()` after it resumed, so a sender whose value
had been taken was told "closed" when the receiver closed the channel before
the sender's turn came — the common "take the last value, then close".

## Decision

- Three channels: `UnbufferedChannel` (rendezvous), `BufferedChannel`
  (capacity at least 1, 3024 otherwise) and `BroadcastChannel` (each
  subscriber its own buffered channel; a full one misses the value).
- A waiting fiber suspends with `Fiber::suspend()`; its counterpart resumes it
  through a deferred callback on the loop. A waiting sender is resumed with
  the outcome: taken, or the channel closed first (3020). A value handed over
  before `close()` counts as delivered.
- Values buffered before `close()` can still be received; then `receive()`
  returns null (ADR-003). Waiting receivers get null at `close()`.
- Misuse — sending on a closed channel, null, a send that would wait on a
  full buffer outside a fiber (3021), any other wait outside a fiber
  (3023) — throws `ChannelMisuseException`, in the Configuration family: as
  in Go, these are protocol bugs, not conditions to retry.
- `trySend()` and `tryReceive()` never wait and work outside fibers.

## Consequences

- A producer can close right after its consumer took the last value without
  being told the value was lost.
- Waiting needs a fiber: FiberWorker tasks have one; elsewhere only the try
  variants are usable.
- A broadcast to a slow subscriber loses values by design.

## Alternatives Considered

- **Check `isClosed()` after resuming (the 4.2 review).** Rejected: it
  confuses "closed after delivery" with "closed before".
- **Waiting through event-loop suspensions instead of raw fibers.**
  Rejected for now: a suspension in {main} runs the loop, and channels must
  refuse to wait there.
- **Blocking broadcasts.** Rejected: one slow subscriber would stall all.

## References

- Go, "Channel types" and "Close".
- ADR-003, ADR-005.
- https://go.dev/ref/spec#Channel_types
