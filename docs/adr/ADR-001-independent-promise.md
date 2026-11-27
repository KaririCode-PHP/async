# ADR-001 — Independent Promise/A+ Implementation

**Status:** Accepted (amended 2026-11-27)
**Date:** 2026-03-01

## Context

The async stack needs promises with full Promises/A+ semantics: `then()`
returning a new promise (§2.2), adoption of promises and thenables (§2.3),
combinators over a uniform type, and coroutines that yield promises and get
their values back. kariricode/eventloop is a loop, not a promise library:
its 4.2 release removed the `Future`/`Deferred` it used to carry, and its
contract stays limited to callbacks and suspensions.

## Decision

- `Core\Promise` implements the `Contract\Promise` of this package on top of
  the `EventLoop` contract only: `defer()` runs handlers (§2.2.4) and
  `createSuspension()` makes `wait()` possible (ADR-006).
- The resolution procedure: resolving with itself rejects with
  `PromiseMisuseException` 3012; a promise or an object with a `then()`
  method is adopted, its first settlement winning; any other value fulfils.
  `resolve()` therefore takes `mixed`: the caller vouches for the value's
  type, which PHP cannot check.
- Without a loop, handlers run synchronously inside `resolve()`/`reject()`,
  and `wait()` on a pending promise throws 3015 at once instead of spinning.
- `Deferred` separates settling from consuming; `PromiseAggregator` combines
  promises and keeps the input's keys and order in its results, whatever
  order the promises settle in; `AsyncRunner` drives generators.

## Consequences

- Handlers always run after the code that registered them, even on a
  settled promise.
- A rejection nobody handles is dropped silently; reporting unhandled
  rejections is an open item.
- Without a loop, a long chain or a generator that yields many times runs as
  nested calls; a loop flattens it into ticks.

## Alternatives Considered

- **Build on the loop's `Future` (4.1 line).** Rejected: removed from
  kariricode/eventloop 4.2, and it had single-shot semantics only.
- **Spin-wait in `wait()` without a loop (4.0 and 4.1).** Rejected: nothing
  can settle the promise while the spin runs.
- **Sort the combinators' results by key (the 4.2 review).** Rejected: string
  keys came back alphabetically, not in the order given.

## References

- Promises/A+; ECMAScript promise combinators.
- ADR-006; kariricode/eventloop ADR-003.
- https://promisesaplus.com/
