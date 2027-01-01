# SPEC-001 — Async Component

**Version:** 6.2.0
**Date:** 2026-12-28 (6.0.0: 2026-12-18, 4.3.0: 2026-12-13)
**Status:** Normative
**Implements:** ARFA 1.3 P2 (Composition), P3 (Adaptive Routing), P4
(Protocol Agnosticism), P5 (Observability); ADR-001 to ADR-011

This specification replaces SPEC-001 to SPEC-003 of the 4.1 line. The key
words MUST, MUST NOT, SHOULD and MAY are used as in RFC 2119.

## 1. Scope

kariricode/async composes asynchronous work on one kariricode/eventloop
loop: Promises/A+ promises and their combinators, generator coroutines,
CSP-style channels between fibers, a pool of fiber workers, and schedulers
for queued, delayed, recurring and cron tasks. Optional bridges run PSR-16
caches, PSR-14 dispatchers and kariricode/contract circuit breakers through
promises. Everything runs on one thread: the package adds no parallelism,
only interleaving at the points where a fiber waits.

The loop comes from the caller, typed as the `EventLoop` contract. The
package holds no process-wide loop and no static state.

## 2. Types

| Namespace | Type | Role |
|---|---|---|
| `Contract` | `Promise` | `then()`, `catch()`, `finally()`, `wait()` and the `$state` property; extends kariricode/contract's `Async\Promise` (§3, ADR-010) |
| `Contract` | `Awaitable` | Anything a coroutine can yield: `toPromise()` (§5) |
| `Contract` | `Channel` | The channel operations (§6) |
| `Contract` | `Worker` | `submit()`, `stop()`, `$id`, `$status` (§7) |
| `Contract` | `Scheduler` | `schedule()`, `delay()`, `every()`, `cancel()`, `$pendingCount` (§8) |
| `Core` | `Promise` | The `Promise` implementation (§3) |
| `Core` | `Deferred` | A promise and the right to settle it, kept apart (§3.6) |
| `Core` | `PromiseAggregator` | `all()`, `race()`, `any()`, `allSettled()` (§4) |
| `Core` | `PromiseFactory` | kariricode/contract's `Async\PromiseFactory` on one loop: `resolved()`, `rejected()` (§3.5, ADR-010) |
| `Core` | `PromiseInspector` | `isPending()`, `isFulfilled()`, `isRejected()`, `isSettled()` |
| `Core\Coroutine` | `AsyncRunner` | `run()` and `parallel()` (§5) |
| `Core\Coroutine` | `GeneratorCoroutine` | A generator function as an `Awaitable` (§5) |
| `Core\Channel` | `UnbufferedChannel` | The rendezvous channel (§6.2) |
| `Core\Channel` | `BufferedChannel` | The channel with a fixed buffer (§6.3) |
| `Core\Channel` | `BroadcastChannel` | Lossy fan-out to subscribers (§6.4) |
| `Core\Channel` | `ChannelIterator` | `foreach` over a channel until it closes (§6.5) |
| `Core\Worker` | `FiberWorker` | One worker: each task in a fiber of its own (§7.1) |
| `Core\Worker` | `WorkerPool` | Least-loaded dispatch and a priority backlog (§7.2) |
| `Core\Worker` | `WorkerTask` | A backlog entry: the task, its deferred and its priority |
| `Core\Scheduler` | `TaskScheduler` | The `Scheduler` implementation (§8.1) |
| `Core\Scheduler` | `CronScheduler` | Tasks on cron expressions (§8.2) |
| `Core\Scheduler` | `CronExpression` | A parsed five-field expression (§8.3) |
| `Integration` | `ArfaAsyncProcessor` | Sequential and parallel steps (§9.1) |
| `Integration` | `CacheIntegration` | A PSR-16 cache through promises (§9.2) |
| `Integration` | `EventDispatchBridge` | A PSR-14 dispatch through a promise (§9.3) |
| `Integration` | `CircuitBreakerBridge` | Operations under a `ManualCircuitBreaker` (§9.4) |
| `Provider` | `AsyncServiceProvider` | The container bindings (§10) |
| `ValueObject` | `AsyncConfiguration` | `maxWorkers` and `broadcastBufferCapacity` (§10) |
| `ValueObject` | `PoolLimits` | The counts of a `WorkerPool`, its backlog and when a slot is free (§7.2) |
| `ValueObject` | `TaskDescriptor` | A scheduled task's id, priority, time and interval |
| `Enum` | `PromiseState` | `Pending`, `Fulfilled`, `Rejected` |
| `Enum` | `TaskPriority` | `Critical` (0) to `Idle` (4) |
| `Enum` | `WorkerStatus` | `Idle`, `Running`, `Stopped` |
| `Exception` | `AsCode` | The codes of block 3000–3049, prefix AS (§11) |
| `Exception` | `AsyncException` | The marker every exception of the package implements, with `$errorCode` (§11) |
| `Exception` | `InvalidConfigurationException` | Interface of 3002, 3024, 3040: the package configured wrong |
| `Exception` | `PromiseMisuseException` | Interface of 3012, 3015, 3016 |
| `Exception` | `ChannelMisuseException` | Interface of 3020 to 3023 |
| `Exception` | `InvalidSettingException`, `InvalidCapacityException`, `InvalidCronExpressionException` | Configuration: a setting out of range (3002), a buffer below 1 (3024), a cron expression that breaks its rules (3040) |
| `Exception` | `ResolvedWithItselfException`, `WaitWithoutLoopException`, `NothingToAwaitException` | Configuration: 3012, 3015, 3016 |
| `Exception` | `ChannelClosedException`, `ChannelFullException`, `NullSentException`, `OutsideFiberException` | Configuration: 3020 to 3023 |
| `Exception` | `WorkerMisuseException` | Configuration: a stopped worker or pool (3032) |
| `Exception` | `WorkerCapacityException` | Runtime: a worker at its fiber limit, or a pool whose workers and backlog are full (3030) |
| `Exception` | `AggregateException` | Runtime: every promise of `any()` rejected (3014) |

## 3. Promises

### 3.1 States

A promise is `Pending`, then `Fulfilled` with a value or `Rejected` with a
`Throwable`, once. Later calls of `resolve()` and `reject()` MUST be
ignored. `$state` reads the state.

A promise resolved with one that is still pending (§3.2) is `Pending` itself,
and the other decides its outcome: a later `resolve()` or `reject()` MUST be
ignored then too (Promises/A+ §2.3.2.1).

### 3.2 Resolution (Promises/A+ §2.3)

`resolve($value)` on a pending promise:

1. `$value` is the promise itself: it rejects with
   `ResolvedWithItselfException` (3012).
2. `$value` is a `Contract\Promise`: the promise adopts its state when it
   settles.
3. `$value` is an object with a `then()` method: `then()` is called once
   with two callbacks. The first call of either counts, a fulfilment that
   adopts a promise still pending included; later calls are ignored. If
   `then()` throws before a callback was called, the promise rejects with
   what it threw.
4. Anything else fulfils the promise.

The type of the final value is the caller's promise: PHP cannot check it.

### 3.3 Handlers (§2.2)

`then($onFulfilled, $onRejected)` returns a new promise. When the promise
settles, the matching handler runs and the new promise resolves with what
it returns, or rejects with what it throws. A missing handler passes the
outcome on unchanged. `catch()` is `then(null, $onRejected)`; `finally()`
runs its callback on either outcome and passes the outcome on, or rejects
with what the callback throws.

With a loop, handlers MUST run in deferred callbacks, after the code that
registered or settled them, even on a promise already settled (§2.2.4).
Without a loop they run synchronously when the promise settles.

A rejection that no handler takes is dropped. There is no unhandled
rejection report.

### 3.4 Waiting (ADR-006)

`wait()` returns the value of a fulfilled promise and throws the reason of
a rejected one. On a pending promise:

| Where | What happens |
|---|---|
| In a fiber | the fiber is suspended until the promise settles; the loop and other fibers go on |
| In `{main}`, outside the loop | the loop runs until the promise settles |
| In a loop callback, outside a fiber | kariricode/eventloop throws `LoopMisuseException` (2002) |
| In `{main}`, and the loop runs out of work first | `LoopMisuseException` (2003): nothing could settle the promise |
| Without a loop | `WaitWithoutLoopException` (3015), at once |

The fiber goes on in a microtask of the loop, after the handler that saw the
promise settle. An exception that leaves it MUST reach the loop: its error
handler (`EventLoop::handleErrorsWith()`), or the caller of `run()`. A wait
that ended without the promise, because the loop stopped (2003) or because
something else threw into it, is not resumed when the promise settles.

In `{main}` it is `wait()` that runs the loop. What a callback of the loop throws
without an error handler therefore leaves `wait()`, although the promise is still
pending; `{main}` MAY wait for it again.

### 3.5 Factories

`Promise::resolved($value, $loop)` and `Promise::rejected($reason, $loop)`
return settled promises. `Promise::delay($seconds, $loop)` fulfils with
null after `$seconds`; `Promise::defer($callable, $loop)` calls `$callable`
on the next tick and settles with its result or failure.

`Core\PromiseFactory`, built on one loop, implements kariricode/contract's
`Async\PromiseFactory`: `resolved($value)` is `Promise::resolved($value,
$loop)`, which adopts a promise or a thenable, and `rejected($reason)` is
`Promise::rejected($reason, $loop)`. With `Contract\Promise` extending the
contract's `Async\Promise`, a package that may not require this one
composes these promises through kariricode/contract (ADR-010).

### 3.6 Deferred

`Deferred` holds a promise (`$promise`) and settles it with `resolve()` and
`reject()`. Code that produces a value keeps the deferred; code that waits
for it gets only the promise.

## 4. Combinators

| Method | Fulfils | Rejects | Empty input |
|---|---|---|---|
| `all()` | with every value, when all fulfil | with the first rejection | `[]` |
| `race()` | like the first promise to settle | like the first promise to settle | never settles |
| `any()` | with the first fulfilment | with `AggregateException` (3014) when all reject | `NothingToAwaitException` (3016) |
| `allSettled()` | with `['status' => 'fulfilled', 'value' => …]` or `['status' => 'rejected', 'reason' => …]` for each | never | `[]` |

Results MUST keep the input's keys and order, whatever order the promises
settle in. `AggregateException::$reasons` lists the reasons in input order
and chains the first. Inputs are arrays or iterators; a key a generator
repeats keeps its last promise. Settlements after the result is decided
change nothing.

## 5. Coroutines

`AsyncRunner::run($coroutine, $loop)` calls `$coroutine`. A generator is
driven: each value it yields is awaited — a `Contract\Promise`, an
`Awaitable` through `toPromise()`, or any other value, which counts as
already fulfilled — and the outcome is sent back into it, or the reason
thrown into it. The returned promise settles with what the generator
returns or throws, and rejects if a yielded `Awaitable` cannot produce its
promise. A callable that returns anything but a generator fulfils the
promise with it; one that throws rejects it.

With a loop, each step after the first runs from the settlement of what was
yielded; without one, steps nest synchronously, so a generator that yields
many times needs a loop.

`AsyncRunner::parallel($coroutines, $loop)` runs several coroutines at once
and combines them as `all()` does: results keyed like the input, or the
first failure.

`GeneratorCoroutine` wraps a generator function as an `Awaitable`. Each
`toPromise()` starts a new run.

## 6. Channels (ADR-002, ADR-003)

### 6.1 The contract

| Operation | Behaviour |
|---|---|
| `send($value)` | hands the value over; MAY suspend the calling fiber until it is taken or there is room |
| `receive()` | takes a value; MAY suspend the calling fiber until one comes; null once the channel is closed and drained |
| `trySend($value)` | hands the value over if it can at once; `false` otherwise or on a closed channel |
| `tryReceive(&$value)` | takes a value if one is there at once; `false` otherwise |
| `close()` | no more values; waiting receivers get null, waiting senders throw 3020 |
| `isClosed()`, `isEmpty()`, `count()` | the state: closed, nothing to take, values buffered |

Rules:

- Null is the close signal, so `send(null)` and `trySend(null)` MUST throw
  `NullSentException` (3022).
- An operation that would wait outside a fiber throws 3023 — except a full
  buffer, which throws 3021 and names `trySend()`.
- `send()` on a closed channel throws 3020, and so does a `send()` still
  waiting when the channel closes. A value taken before `close()` counts as
  delivered: its sender returns normally.
- A fiber resumed by another operation is resumed through a deferred
  callback, not inside the operation.

### 6.2 UnbufferedChannel

No buffer: a value passes from a sender to a receiver directly. `send()`
with a receiver waiting hands the value over and returns; without one it
waits. `trySend()` succeeds only with a receiver waiting, `tryReceive()`
only with a sender waiting. `count()` is always 0; `isEmpty()` is false
while a sender waits.

### 6.3 BufferedChannel

A first-in first-out buffer of `capacity` values, 1 or more (3024).
`send()` gives a value to a waiting receiver, or buffers it, or waits for
room. Taking a value from a full buffer moves the oldest waiting sender's
value into the buffer and lets that sender return. Values buffered before
`close()` can still be received.

### 6.4 BroadcastChannel

`subscribe()` returns a `BufferedChannel` of `subscriberBufferCapacity`
values (64 by default) that receives every later `send()`. `send()` offers
the value to each subscriber with `trySend()` and returns how many took
it: a subscriber whose buffer is full misses it. Null is refused before any
subscriber sees it (3022). A subscriber closed by its owner is dropped at
the next `send()`; `unsubscribe()` drops and closes one, and ignores a
channel that is not a subscriber. One that its owner only forgets stays, with
the values in its buffer. `close()` closes every subscriber;
`send()` and `subscribe()` after it throw 3020.

### 6.5 ChannelIterator

`foreach (new ChannelIterator($channel) as $index => $value)` receives
until the channel is closed and drained, keyed 0, 1, 2… It waits like
`receive()`, so it runs in a fiber unless values are already there.

## 7. Workers (ADR-004)

### 7.1 FiberWorker

`submit($task)` reserves one of `maxConcurrentFibers` slots (16 by
default, 1 or more: 3002) and starts the task in a fiber of its own on the
next tick; the promise settles with the task's result or failure. A task
MAY wait on channels, promises and loop suspensions while other tasks run.
Its slot is free again when its function returns or throws. A pending promise
that it returns holds no slot, unless `holdUntilSettled` is true: then the slot
MUST stay in use until that promise settles, and MUST be free when the first
handler of the outcome runs. It is off by default, because tasks that each return
the promise of a later task of the same worker would wait for ever.
Past the limit `submit()` throws `WorkerCapacityException` (3030); after
`stop()` it throws `WorkerMisuseException` (3032), and tasks in flight
finish.

The status is `Running` while a fiber is in flight, `Idle` when the last
one ends, and stays `Stopped` after `stop()`. A fiber that nothing can
resume any more frees its slot when PHP destroys it; its promise never
settles.

### 7.2 WorkerPool

`workerCount` workers (4 by default, 1 or more) of `maxFibersPerWorker`
fibers each (16). `submit($task, $priority)` gives the task to the worker
with the fewest fibers in flight. When every worker is full the task waits
in a backlog. A task whose promise settled drains it, and so does each `submit()`:
by priority, `Critical` first, then in submission order. A task submitted while
others wait MUST NOT start before a more urgent one, or an older one of its
priority, even when a worker has a free slot. A task that waits for another task
of the same pool keeps its slot: when such tasks hold every slot, none goes on.
`WorkerPool::within($limits, $loop, $metrics)` takes `PoolLimits`, whose counts are
1 or more (3002). Its `holdUntilSettled` goes to every worker (§7.1). With its
`maxBacklog` (0 or more: 3002; `null`, the default, is no limit) a task that finds every slot in use and so
many tasks waiting MUST be refused with `WorkerCapacityException` (3030), whatever
its priority, and is not counted.

`shutdown()` rejects the backlog with 3032 and makes later `submit()`
calls throw it; tasks in flight finish. `$totalSubmitted`,
`$totalCompleted`, `$totalFailed` and `$backlogSize` count the work, and an
optional `MetricsCollector` receives each task's latency, in milliseconds,
as `async.worker.task`. A collector that throws MUST NOT hold up a result or
the backlog: its exception goes to the loop, as in §8.1 without `onError`.

## 8. Scheduling

### 8.1 TaskScheduler

| Method | Behaviour |
|---|---|
| `schedule($task, $priority)` | runs the task on the next tick; the promise settles with its result or failure |
| `delay($task, $seconds)` | runs it once after `$seconds` (0 or more, finite: kariricode/eventloop 2100) |
| `every($task, $seconds)` | runs it every `$seconds` (above 0, finite: 3002) until cancelled |
| `cancel($descriptor)` | stops a delayed or recurring task; an unknown descriptor is ignored |

Tasks queued before a tick runs execute by priority, then in submission
order; a task scheduled while a batch runs waits for the next batch, so
none starves. Each batch takes one deferred callback.

`delay()` and `every()` tasks have no promise. Their failures go to the
`onError` callback given to the constructor, with the task's descriptor,
or are rethrown to the loop, which hands them to its error handler
(`EventLoop::handleErrorsWith()`) or rethrows them from `run()`. With either
handler, a failing `every()` task keeps its schedule. After `run()` rethrows,
it keeps it too, and the next `run()` goes on with it.

`$pendingCount` counts the tasks queued, delayed or recurring that have not
started; a recurring task counts until it is cancelled. Descriptor ids are
`task-1`, `task-2`… per scheduler.

### 8.2 CronScheduler (ADR-007)

`register($expression, $task)` validates the expression (3040) and returns
a descriptor (`cron-1`, `cron-2`…); `unregister()` removes it. `start()`
plans the first poll and `stop()` cancels the one that is planned; both are
idempotent. Each poll reads the PSR-20 clock in UTC, and once per minute since
the epoch runs the tasks whose expression matches, each in a deferred callback.
It then plans the next poll by that clock: after `pollIntervalSeconds` (above 0
and at most 60: 3002), or at the start of the next minute if that is earlier. So
timers that fire a little late MUST NOT add up to a skipped minute. A minute in
which no poll ran, because the loop was blocked, is not caught up. Failures go
to `onError` or the loop, as in §8.1. When the clock fails in a poll, its exception
goes to the loop and the next poll is planned all the same; `register()` and
`start()` read the clock too, and there the caller gets it.

When the clock is set back, minutes come again. As in cron(8), after a step of
less than 180 minutes a task at a fixed time MUST NOT run in a minute up to the
last one in which it ran. A task with a `*` in the minute or the hour follows the
new clock, but MUST NOT run in a minute less than 5 before the last one in which
it ran: a correction by seconds repeats no run. After a step of 180 minutes or more
every task follows the new clock.

### 8.3 CronExpression

Five fields separated by spaces: minute (0–59), hour (0–23), day of month
(1–31), month (1–12), day of week (0–7, where 0 and 7 are Sunday). Each
field is a comma-separated list of `*`, `a`, `a-b`, `*/n`, `a-b/n` and
`a/n` (from `a` to the end of the field). Names (`MON`, `JAN`), a sixth
field, values out of range, ranges that go down and steps of 0 throw 3040 with
the field named. A date that never comes,
such as 30 February, is accepted and matches no moment. As in Vixie cron, when
both day fields are restricted a day matches if either does; a field is
restricted when it is anything but `*`, so `*/2` is. `matches($moment)` reads
`$moment` in its own time zone.

## 9. Integrations (ADR-008)

Each bridge runs its work in a deferred callback and settles a promise with
the result or the failure.

### 9.1 ArfaAsyncProcessor

`executeSequential($input, $steps)` passes each step's output to the next
and fulfils with the last one; a failure skips the remaining steps.
`executeParallel($input, $steps)` gives every step the same input and
combines them as `all()` does. `wrapStep($step)` runs one step.

### 9.2 CacheIntegration

`getAsync()`, `storeAsync()`, `deleteAsync()` and `remember()` over a
`Psr\SimpleCache\CacheInterface`. `remember()` computes and stores the value
only on a miss. When the computation returns a promise or a thenable (§3.2),
the value it fulfils with is stored, and nothing when it rejects. Until it
settles, a call of the same object that misses the key MUST get that outcome and
compute nothing; after a failure the next call computes again.

### 9.3 EventDispatchBridge

`dispatchAsync($event)` dispatches through a
`Psr\EventDispatcher\EventDispatcherInterface` and fulfils with the event;
a listener's failure rejects.

### 9.4 CircuitBreakerBridge

Runs an operation, synchronous or returning a promise, under a
`KaririCode\Contract\Resilience\ManualCircuitBreaker`:

1. The timeout (above 0, finite: 3002) is checked first, so a refused call
   never holds a permit.
2. `acquirePermit()`; a refusal rejects with the breaker's
   `CallNotPermittedException`, and the operation does not run.
3. The operation runs on the next tick. Its value, or the fulfilment of the
   promise or thenable (§3.2) it returns, records a success; a throw or a
   rejection records a failure; the timeout firing first records a failure
   and rejects with kariricode/async-primitives' `TimeoutException`. The
   permit is settled exactly once; an outcome after the timeout is dropped,
   and an operation whose turn comes after the timeout does not run. A
   breaker that throws as it records MUST NOT keep the outcome from the
   promise: its exception goes to the loop, as in §8.1 without `onError`.

`isOpen()` is advisory: admission is the permit's.

## 10. Service provider

`AsyncServiceProvider::register()` binds, as singletons on the container's
`EventLoop` binding: `PromiseAggregator`, `WorkerPool` (`maxWorkers`
workers), `TaskScheduler`, `CronScheduler`, `ArfaAsyncProcessor` and
`BroadcastChannel` (`broadcastBufferCapacity`) and `PromiseFactory`. The
`Scheduler` contract resolves the `TaskScheduler` binding, and
kariricode/contract's `Async\PromiseFactory` the `PromiseFactory` one
(ADR-010). Without an `EventLoop` binding it adds
one from `LoopFactory`, which the application must run. A binding that
resolves to the wrong type throws 3002 when a service is first resolved.
`register()` resolves nothing; `boot()` does nothing.

`AsyncConfiguration` takes `maxWorkers` (4) and `broadcastBufferCapacity`
(64), each 1 or more (3002).

## 11. Exceptions (ADR-005, ADR-011)

Each code has its own final class, which implements `AsyncException` and
one kariricode/contract family through a kariricode/exception base, has a
private constructor that fixes the code, and is built only by named
constructors, one per rule, that take no text from their callers. Messages
are fixed text prefixed `[AS_<code>]`; an identifier goes through
`quote()`, and a rejected value stays out of the message as typed data
(E-047). The interfaces `InvalidConfigurationException`,
`PromiseMisuseException` and `ChannelMisuseException` take the failures of
their codes.

| Code | Case | Named constructors | Interface | Family |
|---|---|---|---|---|
| 3002 | `InvalidConfiguration` | `InvalidSettingException::belowOne()`, `InvalidSettingException::belowZero()`, `InvalidSettingException::notPositiveSeconds()`, `InvalidSettingException::pollInterval()`, `InvalidSettingException::taskSchedulerBinding()`, `InvalidSettingException::eventLoopBinding()` | `InvalidConfigurationException` | Configuration |
| 3012 | `ResolvedWithItself` | `ResolvedWithItselfException::sameObject()` | `PromiseMisuseException` | Configuration |
| 3014 | `AllRejected` | `AggregateException::allRejected()` | — | Runtime |
| 3015 | `WaitWithoutLoop` | `WaitWithoutLoopException::pending()` | `PromiseMisuseException` | Configuration |
| 3016 | `NothingToAwait` | `NothingToAwaitException::forAny()` | `PromiseMisuseException` | Configuration |
| 3020 | `ChannelClosed` | `ChannelClosedException::onSend()`, `ChannelClosedException::whileSending()`, `ChannelClosedException::onSubscribe()` | `ChannelMisuseException` | Configuration |
| 3021 | `ChannelFull` | `ChannelFullException::withoutFiber()` | `ChannelMisuseException` | Configuration |
| 3022 | `NullSent` | `NullSentException::reservedForClose()` | `ChannelMisuseException` | Configuration |
| 3023 | `OutsideFiber` | `OutsideFiberException::wouldWait()` | `ChannelMisuseException` | Configuration |
| 3024 | `InvalidCapacity` | `InvalidCapacityException::belowOne()` | `InvalidConfigurationException` | Configuration |
| 3030 | `WorkerAtCapacity` | `WorkerCapacityException::atCapacity()`, `WorkerCapacityException::backlogFull()` | — | Runtime |
| 3032 | `WorkerStopped` | `WorkerMisuseException::stopped()` | — | Configuration |
| 3040 | `InvalidCronExpression` | `InvalidCronExpressionException::fieldCount()`, `InvalidCronExpressionException::fieldSyntax()`, `InvalidCronExpressionException::fieldRange()` | `InvalidConfigurationException` | Configuration |

The block is 3000–3049: 3000–3009 configuration, 3010–3019 promises,
3020–3029 channels, 3030–3039 workers, 3040–3049 scheduling. From 4.2.0
on a code MUST NOT be renumbered or reused; a new one takes the next free
number in its range (ADR-005). Failures that
come from other packages keep their own codes: kariricode/eventloop's
`LoopMisuseException` (2002, 2003, and 2100 for an invalid delay),
kariricode/async-primitives' `TimeoutException`, the breaker's
`CallNotPermittedException`.

## 12. Event loop use

| Method | Used by |
|---|---|
| `defer()` | promise handlers, `Promise::defer()`, worker task starts, scheduler batches, cron tasks, bridges |
| `delay()` | `Promise::delay()`, `TaskScheduler::delay()`, the cron poll, the breaker's timeout |
| `repeat()` | `TaskScheduler::every()` |
| `queue()` | the end of a `Promise::wait()`, the latency of a pool task, the outcome recorded on a breaker |
| `cancel()` | `TaskScheduler::cancel()`, `CronScheduler::stop()`, the breaker's timeout |
| `createSuspension()` | `Promise::wait()` |

## 13. Limits

- **Cancellation.** kariricode/eventloop's cancellation tokens are not
  threaded through promises, workers or schedulers: a promise cannot be
  cancelled, and a timed-out operation is not interrupted.
- **Kept handlers.** A pending promise keeps every handler added to it. A process
  that runs for long and races each job against one promise that stays pending
  keeps the result of every job.
- **One thread.** A task that blocks without waiting on the loop (CPU work,
  blocking I/O) stalls every fiber.
- **Units.** Durations are float seconds, as in kariricode/eventloop;
  latencies reported to metrics are milliseconds, as in
  kariricode/async-primitives.
