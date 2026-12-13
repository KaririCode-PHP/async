# ADR-010 — The Contract's Promise Port

**Status:** Accepted
**Date:** 2026-12-13

## Context

kariricode/contract 2.16.0 adds `Async\Promise` and `Async\PromiseFactory`
(its ADR-013), the port through which a package that may not require this
one composes asynchronous work: kariricode/framework's pipeline of ARFA
1.3's Algorithm 2, its ADR-017. The port asks for what this package's
promises already do: Promises/A+, a promise that settles once, `then()` with
adoption, and errors that propagate until a handler recovers them.

## Decision

- `Contract\Promise` extends the contract's `Async\Promise`. Its `then()`
  returns this package's promise, a covariant return; nothing else of the
  interface changes.
- `Core\PromiseFactory` implements the contract's `Async\PromiseFactory`
  on one event loop: `resolved()` is `Promise::resolved()`, which adopts a
  promise or a thenable, and `rejected()` is `Promise::rejected()`.
- `AsyncServiceProvider` binds `Core\PromiseFactory` as a singleton on the
  container's loop, and the contract's name to the same instance, as it
  does for the scheduler.
- composer.json requires kariricode/contract `^2.16`.

## Consequences

- A consumer that knows only kariricode/contract gets this package's
  promises from the container, on the loop the application runs.
- The port has no `wait()`: a consumer returns the promise to the code that
  owns the loop, which waits as ADR-006 describes.

## Alternatives Considered

- **An adapter class that wraps a `Promise` in the port.** Rejected: every
  handler would cross two objects, and the promises a handler returns would
  need unwrapping; the interface already has the port's method.

## References

- kariricode/contract ADR-013; kariricode/framework ADR-003 and ADR-017.
- ADR-001 (Independent Promise/A+ Implementation); ADR-006 (waiting).
- ARFA 1.3 §4.3 (Algorithm 2) and §6.3; Promises/A+ 1.1.
