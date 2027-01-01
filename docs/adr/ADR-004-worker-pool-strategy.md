# ADR-004 — Fiber-Based Worker Pool

**Status:** Accepted (amended 2027-01-01)
**Date:** 2026-03-01

## Context

Tasks need bounded, fair, priority-aware concurrency on one loop. Up to
4.0.1 no fiber was created at all, so tasks could not wait on channels; the
4.1 review started one fiber per task. The 4.2 review's pool kept its
backlog in an `SplPriorityQueue` keyed by priority alone, which does not keep
insertion order for equal priorities: five Normal tasks came back first,
fifth, fourth, third, second.

## Decision

- `FiberWorker` runs each task in a fiber of its own, started from a deferred
  callback, and counts it from `submit()` until it ends. Beyond
  `maxConcurrentFibers`, `submit()` throws `WorkerCapacityException` 3030
  (Runtime: the same submission succeeds once a fiber ends); after `stop()`
  it throws `WorkerMisuseException` 3032. The count is released in a
  `finally`, so a fiber that nothing can resume frees its slot when PHP
  destroys it.
- `WorkerPool` sends each task to the worker with the fewest fibers in
  flight; when every worker is full, the task waits in a backlog ordered by
  priority and then by submission (the priority is `[-priority, -sequence]`).
  Each finished task, fulfilled or rejected, drains the backlog.
- `shutdown()` refuses later submissions and rejects the backlog with 3032;
  tasks in flight finish. The workers are the pool's own, so the pool's
  flag is enough to stop new work.

## Amendment — a slot until the promise settles, and a limit for the backlog (2027-01-01)

- `holdUntilSettled` keeps the slot of a task until the promise that it returns
  settles, so the limit also holds for an operation that the task only starts. It
  is off by default: tasks that each return the promise of another task of the
  same pool would hold every slot and wait for ever. The worker registers its own
  handler first, so the pool finds the slot free when it hears of the outcome.
- `maxBacklog` limits how many tasks wait. One more is refused with 3030, as a
  full `FiberWorker` does, also when it is more urgent than those that wait: to drop
  one of them instead would reject a promise that somebody already holds.
- `WorkerPool::within()` takes both with the other counts in a `PoolLimits`, and the
  constructor stays as it was, with four parameters (KaririCode Specification §13).

## Consequences

- Tasks of one priority run in the order they were submitted.
- The worker scan is linear in the number of workers, which stays small.
- A task that waits forever keeps its slot.

## Alternatives Considered

- **Round-robin or random dispatch.** Rejected: blind to the actual load.
- **A queue inside each worker instead of a pool backlog.** Rejected: a task
  could wait behind a slow worker while another is idle.
- **Throw `poolExhausted()` from the worker as a pool error (the 4.2
  review).** Rejected: the worker is at capacity, not a pool; the message now
  names the worker.

## References

- PHP manual, Fibers and SplPriorityQueue.
- ADR-005.
- https://www.php.net/manual/en/class.splpriorityqueue.php
