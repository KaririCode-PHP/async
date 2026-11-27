# ADR-006 — Waiting and Errors on kariricode/eventloop 4.2

**Status:** Accepted
**Date:** 2026-11-27

## Context

kariricode/eventloop 4.2.0, the first published release of the loop,
changed what this package relies on: `setErrorHandler()` became
`handleErrorsWith()`; a suspension in {main} refuses to run the loop from
inside a loop callback (2002) and throws when the loop stops before it is
resumed (2003) instead of returning null; one settled before `suspend()`
returns at once. The 4.2 review of this package was written against the
4.1 loop, where `Promise::wait()` inside a callback nested the loop and a
promise nobody settled made `wait()` return null.

## Decision

- Require kariricode/eventloop `^4.2`.
- `Promise::wait()` waits through `createSuspension()`: in a fiber it parks
  the fiber; in {main} it runs the loop. Inside a loop callback, code that
  waits must run in a fiber (a FiberWorker task); the loop reports misuse.
- Tasks without a promise — `TaskScheduler::delay()` and `every()`, cron
  tasks — let failures reach the loop, whose `handleErrorsWith()` handler
  receives them, or which rethrows them from `run()`; an `onError` closure
  per scheduler takes them instead.
- `AsyncServiceProvider` binds a loop from `LoopFactory` when the container
  has none, so the services always run on a loop the application can reach;
  a binding that is not an `EventLoop` is refused (3002) instead of being
  replaced by a hidden loop.

## Consequences

- A promise that can never settle makes `wait()` in {main} throw instead of
  returning null.
- Scheduled failures are never silent: a handler, `onError` or `run()`
  receives them.

## Alternatives Considered

- **Support both loop versions.** Rejected: 4.1 was never published.
- **A provider that falls back to a loop of its own (the 4.2 review).**
  Rejected: services scheduled on a loop nobody runs never run.

## References

- kariricode/eventloop ADR-003, ADR-006 and ADR-011.
- ADR-001.
- https://github.com/KaririCode-PHP/eventloop
