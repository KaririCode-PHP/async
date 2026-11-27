# ADR-003 — Null Sentinel Protocol

**Status:** Accepted (amended 2026-11-27)
**Date:** 2026-03-01

## Context

`receive()` must tell its caller that the channel is closed and drained.
Throwing breaks `foreach` consumption, a result envelope costs an allocation
per value; Go returns the zero value. The 4.2 review reserved null but let
it be sent, so a sent null ended a `ChannelIterator` early.

## Decision

- `receive()` returns null only when the channel is closed and drained;
  `ChannelIterator` stops on null from a closed channel.
- `send()`, `trySend()` and `BroadcastChannel::send()` refuse null with
  `ChannelMisuseException` 3022, before any subscriber gets it.

## Consequences

- A null in a channel can only mean "closed and drained".
- Values that may be null need an envelope of the application's.

## Alternatives Considered

- **Leave null sendable with a warning in the docs (the 4.2 review).**
  Rejected: the failure showed up far from its cause, as a consumer that
  stopped early.
- **A result envelope per value.** Rejected: an allocation per value for a
  case the refusal already covers.

## References

- Go, "Receive operator".
- ADR-002.
- https://go.dev/ref/spec#Receive_operator
