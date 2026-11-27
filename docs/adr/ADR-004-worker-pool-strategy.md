# ADR-004: Fiber-Based Worker Pool with Least-Loaded Dispatch

## Status: Accepted
## Date: 2026-03-01

## Context

The Async component needs a worker abstraction for managing concurrent
task execution. Key requirements:

1. Cooperative multitasking (Fiber-based, not process-based)
2. Bounded concurrency to prevent resource exhaustion
3. Fair task distribution across workers
4. Priority-aware scheduling for mixed workloads

## Decision

### Worker model: FiberWorker

Each `FiberWorker` manages a pool of Fibers up to `maxConcurrentFibers`.
Tasks are dispatched via `EventLoop::defer()`, which schedules the task
as a callback on the next loop tick. The Fiber may suspend during I/O,
allowing other fibers to run cooperatively.

Capacity is enforced: `submit()` throws `WorkerException::poolExhausted()`
when `activeFibers >= maxConcurrentFibers`.

### Dispatch strategy: Least-loaded

`WorkerPool::selectWorker()` iterates all active workers and picks the
one with the fewest active fibers. This distributes load evenly without
requiring round-robin bookkeeping.

Alternatives considered:
- **Round-robin**: Simpler but ignores actual load; overloads workers
  with slow tasks.
- **Random**: Poor worst-case behavior under skewed workloads.
- **Power-of-two-choices**: Good for large pools, overkill for 4–16 workers.

### Backlog with priority queue

When all workers are at capacity, tasks queue in an `SplPriorityQueue`
ordered by `TaskPriority` (lower enum value = higher priority). After
each task completion, `drainBacklog()` attempts to dispatch queued tasks.

### Shutdown semantics

`shutdown()` stops all workers and rejects remaining backlog tasks with
`WorkerException::alreadyStopped()`, ensuring no task is silently lost.

## Consequences

### Positive
- Bounded concurrency prevents Fiber/memory exhaustion
- Least-loaded dispatch adapts to heterogeneous task durations
- Priority backlog prevents starvation of critical tasks

### Negative
- Linear scan in `selectWorker()` — O(workerCount) per dispatch
- No work-stealing between workers (Fibers are worker-local)

### ARFA 1.3
- P3 (Adaptive): Least-loaded selection adapts to runtime conditions
- P5 (Observable): Optional MetricsCollector records task latency

## Amendment (2026-09-30, 4.1.0)

Up to 4.0.1 `FiberWorker` ran each task directly in a loop callback: no fiber
was created anywhere in the package, so tasks could not block on channels
(verified: a send on a full buffer failed instead of waiting). 4.1.0 applies
this ADR as written — each task runs in its own Fiber started from a loop
callback — and reserves the concurrency slot at `submit()`, so a burst of
submissions within one tick is capped and least-loaded dispatch sees real
counts.
