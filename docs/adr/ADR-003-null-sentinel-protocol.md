# ADR-003: Null Sentinel Protocol for Channel Termination

## Status: Accepted
## Date: 2026-03-01

## Context

`Channel::receive()` must signal to the caller that the channel is closed
and fully drained — no more values will ever arrive. Three options:

1. **Throw exception on closed+empty**: Disrupts `foreach` iteration flow
   and forces `try/catch` on every receive call.
2. **Return a `Result<T>` envelope**: Type-safe but adds allocation overhead
   per receive and complicates the API with unwrapping.
3. **Return `null` as sentinel**: Zero overhead, matches Go's zero-value
   semantics, enables clean iteration via `ChannelIterator`.

## Decision

`receive()` returns `null` **only** when the channel is closed AND drained.
`null` is therefore a reserved value — it MUST NOT be sent through channels.

The template constraint `@template TValue of non-null` documents this at
the type level. `ChannelIterator` relies on `$value === null && isClosed()`
to terminate the foreach loop.

## Consequences

### Positive
- Zero-allocation termination signal
- Clean `foreach` iteration via `ChannelIterator`
- Matches Go channel semantics (familiar to systems programmers)

### Negative
- `null` cannot be a valid channel payload
- Type constraint only enforced at PHPDoc level (runtime allows null sends)

### Mitigation
- The contract PHPDoc explicitly states the restriction
- Applications needing nullable payloads can wrap in `Optional<T>` or use
  a typed envelope VO
