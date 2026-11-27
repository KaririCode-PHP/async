# ADR-001: Independent Promise/A+ Implementation

## Status: Accepted
## Date: 2026-03-01

## Context

EventLoop V4.1 provides `Future<T>` / `Deferred<T>` for single-shot async
results. The Async component requires full Promise/A+ semantics that go
beyond single-shot resolution:

1. **Chaining**: `then()` returns a new promise (spec §2.2), enabling
   `f₁ ∘ f₂ ∘ ... ∘ fₙ` composition.
2. **Aggregation**: `all()`, `race()`, `any()`, `allSettled()` combinators
   require a uniform Promise type.
3. **Thenable adoption** (spec §2.3.3): interop with third-party objects
   that expose a `.then()` method.
4. **Coroutine integration**: `yield Promise` inside a generator must
   send back the resolved value — requires deep control over resolution.

EventLoop's Future is designed as a low-level primitive: one resolve, one
callback. Retrofitting A+ semantics would bloat EventLoop's contract and
couple it to promise-specific concerns.

## Decision

Implement Promise/A+ as an independent class (`KaririCode\Async\Core\Promise`)
that **uses** EventLoop internally but does not extend or compose Future.

### Integration points with EventLoop

| EventLoop method  | Usage in Promise                              |
|-------------------|-----------------------------------------------|
| `defer()`         | Handler dispatch on next tick (spec §2.2.4)   |
| `createSuspension()` | Blocking `wait()` without busy-loop           |

Promise does NOT call: `run()`, `stop()`, stream/signal methods, or any
timer methods directly (those are used by Scheduler/AwaitHelper).

### Sync fallback mode

When `$loop === null`, handlers execute synchronously and `wait()` uses
a deadline-guarded spin-wait. This enables testing without a running loop.

## Consequences

### Positive
- Full control over resolution procedure (§2.3) including thenable adoption
- Clean separation: EventLoop = I/O multiplexing, Async = composition
- Zero coupling to EventLoop internals — only the contract is used
- Test mode works without event loop infrastructure

### Negative
- ~330 LoC for Promise class vs ~50 if wrapping Future
- Two "promise-like" types in the ecosystem (Future + Promise)

### Mitigation
- Future is internal to EventLoop adapters; Promise is the public API
- Deferred pattern ensures only the creator can settle a Promise
