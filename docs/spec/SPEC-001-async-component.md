# SPEC-001: KaririCode\Async V4.0 Component Specification

## 1. Purpose

Promise/A+ compliant async primitives, coroutine runners, cooperative
worker pools, CSP channels, and ecosystem integration bridges for the
KaririCode Framework.

## 2. Dependencies

```
kariricode/async-primitives ^4.0   → Retry, pool, timeout, metrics
kariricode/eventloop    ^4.1   → Loop, Suspension, CancellationToken
```

Zero duplication contract: Retry/Pool/Timeout live in AsyncPrimitives;
EventLoop/Timer/Signal live in EventLoop. This package adds composition
primitives that neither dependency provides.

## 3. Architecture

```
┌───────────────────────────────────────────────────────────────────┐
│                          Async V4.0                               │
│  ┌──────────┐  ┌───────────┐  ┌────────┐  ┌──────────────────┐  │
│  │ Promise  │  │ Coroutine │  │ Worker │  │    Channel       │  │
│  │ Deferred │  │ AsyncRunner│  │ Pool   │  │ Buffered/Unbuf.  │  │
│  │ Aggreg.  │  │ AwaitHelper│  │ Fiber  │  │ Broadcast/Iter.  │  │
│  └────┬─────┘  └─────┬─────┘  └───┬────┘  └────────┬─────────┘  │
│       │              │             │                │             │
│  ┌────┴──────────────┴─────────────┴────────────────┴──────────┐ │
│  │              Scheduler (Task + Cron)                         │ │
│  └──────────────────────────┬──────────────────────────────────┘ │
│                             │                                    │
│  ┌──────────────────────────┴──────────────────────────────────┐ │
│  │           Integration Bridges (ARFA, Cache, CB, Events)     │ │
│  └─────────────────────────────────────────────────────────────┘ │
└────────────────────────────────┬──────────────────────────────────┘
                                 │ uses
                    ┌────────────┴────────────┐
                    │   EventLoop V4.1        │
                    │   defer/delay/repeat    │
                    │   getSuspension/cancel  │
                    └────────────┬────────────┘
                                 │ uses
                    ┌────────────┴────────────┐
                    │   AsyncPrimitives V4.0      │
                    │   MetricsCollector      │
                    │   TimeoutException      │
                    └─────────────────────────┘
```

## 4. Subsystems

### 4.1 Promise/A+ (Core/)

Full spec compliance per Promises/A+ 1.1:
- §2.1: Three states (Pending → Fulfilled | Rejected), irreversible
- §2.2: `then()` returns a new promise; chaining composes transformations
- §2.3: Resolution procedure handles self-reference, promise adoption,
  thenable interop, and plain value fulfillment

Key classes: `Promise`, `Deferred`, `PromiseAggregator`, `PromiseInspector`,
`AggregateException`

ADR: [ADR-001](../adr/ADR-001-independent-promise.md)
SPEC: [SPEC-002](SPEC-002-promise-compliance.md)

### 4.2 Coroutine (Coroutine/)

Generator-based async/await pattern:
- `AsyncRunner::run()` drives a generator; `yield Promise` → resolved value
- `Promise::delay()` / `defer()` / `parallel()` for common patterns
- `GeneratorCoroutine` wraps generators as `Awaitable` for nesting

### 4.3 Worker (Worker/)

Fiber-based cooperative worker pool:
- `FiberWorker`: single worker with bounded concurrent fibers
- `WorkerPool`: least-loaded dispatch across N workers
- Priority backlog (`SplPriorityQueue`) when all workers at capacity

ADR: [ADR-004](../adr/ADR-004-worker-pool-strategy.md)

### 4.4 Channel (Channel/)

CSP-style inter-coroutine communication:
- `UnbufferedChannel`: strict rendezvous (Go-style)
- `BufferedChannel`: FIFO with configurable capacity + backpressure
- `BroadcastChannel`: fan-out to multiple subscribers (lossy)
- `ChannelIterator`: `foreach` consumption until closed

ADR: [ADR-002](../adr/ADR-002-csp-channels.md),
     [ADR-003](../adr/ADR-003-null-sentinel-protocol.md)
SPEC: [SPEC-003](SPEC-003-channel-contract.md)

### 4.5 Scheduler (Scheduler/)

Task scheduling backed by EventLoop timers:
- `TaskScheduler`: immediate (`defer`), delayed, recurring tasks
- `CronScheduler`: 5-field cron expressions, self-contained parser

### 4.6 Integration (Integration/)

Ecosystem bridges:
- `ArfaAsyncProcessor`: sequential/parallel ARFA pipeline steps
- `CacheIntegration`: async PSR-16 wrapper
- `CircuitBreakerBridge`: runs sync or promise-returning operations under a contract `ManualCircuitBreaker` (permit protocol, settled once; timeout recorded as a failure)
- `EventDispatchBridge`: async PSR-14 event dispatch

## 5. Error Code Allocation

Added in 4.1.0: 3015 `PromiseException::waitWithoutLoop()`, 3016 `emptyAggregate()`, 3023 `ChannelException::outsideFiber()`, 3024 `invalidCapacity()`.

| Range       | Subsystem          | Codes                                    |
|-------------|--------------------|------------------------------------------|
| 3000–3009   | Async lifecycle    | 3002 invalidValue (3001 retired in 4.2.0) |
| 3010–3019   | Promise            | 3010 alreadySettled, 3011 notSettled,     |
|             |                    | 3012 resolutionCycle, 3013 unhandled,     |
|             |                    | 3014 aggregate, 3015 waitTimeout          |
| 3020–3029   | Channel            | 3020 closed, 3021 bufferFull, 3022 empty, 3023 outsideFiber, 3024 invalidCapacity |
| 3030–3039   | Worker             | 3030 poolExhausted, 3031 workerCrashed,   |
|             |                    | 3032 alreadyStopped                       |
| 3040–3049   | Task/Scheduler     | 3040 invalidCron, 3041 notRunning,        |
|             |                    | 3042 executionTimeout                     |

Non-overlapping with AsyncPrimitives (1000–1499) and EventLoop (2000–2499).

## 6. EventLoop Contract Usage

Only 5 methods from the EventLoop contract are used:

| Method           | Used by                                       |
|------------------|-----------------------------------------------|
| `defer()`        | Promise handler dispatch, Worker task start,  |
|                  | Scheduler immediate, Channel Fiber resume     |
| `delay()`        | AwaitHelper::sleep, TaskScheduler::delay,      |
|                  | CircuitBreakerBridge timeout guard            |
| `repeat()`       | TaskScheduler::every, CronScheduler tick      |
| `cancel()`       | TaskScheduler::cancel, CronScheduler::stop,    |
|                  | CircuitBreakerBridge timeout cleanup          |
| `createSuspension()`| Promise::wait() blocking                      |

## 7. ARFA 1.3 Compliance

| Principle | How                                                    |
|-----------|--------------------------------------------------------|
| P1        | ValueObjects readonly, PromiseState irreversible       |
| P2        | Promise chaining, coroutine composition, aggregators   |
| P3        | WorkerPool least-loaded dispatch, backpressure channels|
| P4        | EventLoop contract abstraction, PSR bridges            |
| P5        | MetricsCollector in WorkerPool, domain events          |

## 8. File Inventory

41 source files, 13 test files, ~4,900 LoC total.

| Directory        | Files | Responsibility                            |
|------------------|:-----:|-------------------------------------------|
| Contract/        |   5   | Promise, Awaitable, Channel, Worker, Sched|
| Core/            |   5   | Promise, Deferred, Aggregator, Inspector  |
| Coroutine/       |   3   | AsyncRunner, AwaitHelper, GeneratorCo     |
| Channel/         |   4   | Unbuffered, Buffered, Broadcast, Iterator |
| Worker/          |   3   | FiberWorker, WorkerPool, WorkerTask       |
| Scheduler/       |   2   | TaskScheduler, CronScheduler              |
| Integration/     |   4   | ARFA, Cache, CircuitBreaker, EventDispatch|
| Enum/            |   3   | PromiseState, TaskPriority, WorkerStatus  |
| ValueObject/     |   2   | AsyncConfiguration, TaskDescriptor        |
| Exception/       |   5   | Base + 4 domain exceptions                |
| Provider/        |   1   | AsyncServiceProvider                      |

## 9. Cross-Library Trade-offs and Integration Gaps

### 9.1 CancellationToken not propagated

EventLoop V4.1 provides a full cancellation subsystem (CancellationToken,
CancellationSource, TimeoutCancellation, CompositeCancellation). This
component does not currently integrate with it. Promise chains,
channels, and workers have no cooperative cancellation mechanism
beyond channel close() and worker stop().

Future work: accept `CancellationToken` in `WorkerPool::submit()`,
`Scheduler::schedule()`, and `Promise::delay()` to enable
structured cancellation across async boundaries.

### 9.2 Future (EventLoop) vs Promise (Async)

EventLoop provides `Future<T>` / `Deferred<T>` as a simple single-callback
settlement primitive. This component implements full Promise/A+ with
chaining and aggregation (see ADR-001). The two types coexist:
Future is internal to EventLoop; Promise is the public composition API.

### 9.3 Sync resilience (AsyncPrimitives) not bridged

AsyncPrimitives provides RetryExecutor, PromiseTimeout, and PromiseFallback
for synchronous resilience patterns. This component bridges only
CircuitBreaker, Cache (PSR-16), and EventDispatcher (PSR-14). Async
retry is naturally handled via coroutine loops with Promise::delay()
rather than wrapping sync retry primitives.

### 9.4 Time unit convention

AsyncPrimitives uses `int $milliseconds` for runtime-level APIs. EventLoop
and this component use `float $seconds` following PHP/Revolt conventions.
Callers bridging between layers should convert: `$ms = (int)($sec * 1000)`.
