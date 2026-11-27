# KaririCode\Async

> Part of the KaririCode Framework — ARFA 1.3, Spec V4.0 (conformance level 2).

Promises, generator coroutines, channels, fiber workers and schedulers on
top of `kariricode/eventloop`.

## Why KaririCode\Async

- **Promises with asynchronous handlers** — `then()`, `catch()`, `finally()`
  and a blocking `wait()`; `PromiseAggregator` provides `all()`, `race()`,
  `any()` and `allSettled()`. Compliance notes: `docs/spec/SPEC-002`.
- **Coroutines without callbacks** — `AsyncRunner::run()` drives a generator
  that yields promises and receives their values.
- **Channels** — buffered, unbuffered and broadcast channels that suspend
  the calling fiber when they cannot proceed.
- **Fibers that can block** — `FiberWorker` runs each task in its own
  fiber, so tasks can wait on channels and loop suspensions while other tasks
  run; `TaskScheduler` runs the tasks queued in a tick by priority;
  `CronScheduler` runs tasks on cron expressions.

### When not to use it

If you already use AMPHP or ReactPHP promises, stay with them: this package
builds on `kariricode/eventloop`, not on Revolt.

## Installation

```bash
composer require kariricode/async
```

Requires `kariricode/eventloop` and `kariricode/async-primitives`. Optional:
`psr/simple-cache` (`CacheIntegration`), `psr/event-dispatcher`
(`EventDispatchBridge`), a circuit breaker (`CircuitBreakerBridge`).

## Quick Start

```php
use KaririCode\Async\Coroutine\AsyncRunner;
use KaririCode\Async\Core\Promise;
use KaririCode\EventLoop\LoopDriver;

$loop = new LoopDriver();

AsyncRunner::run(static function () use ($loop): \Generator {
    yield Promise::delay(0.05, $loop);
    $partial = yield Promise::defer(static fn (): int => 20, $loop);

    return $partial + 22;
}, $loop)->then(static function (int $answer): void {
    echo $answer; // 42
});

$loop->run();
```

## Combining Promises

```php
use KaririCode\Async\Core\PromiseAggregator;

(new PromiseAggregator($loop))->all([
    'user' => Promise::defer(static fn (): string => 'ana', $loop),
    'orders' => Promise::defer(static fn (): int => 3, $loop),
])->then(static function (array $results): void {
    // ['orders' => 3, 'user' => 'ana'] — keys are kept
});
```

`wait()` blocks until a promise settles, driving the loop meanwhile:
`Promise::defer(fn () => 'done', $loop)->wait()` returns `'done'`.

## Channels

```php
use KaririCode\Async\Channel\UnbufferedChannel;
use KaririCode\Async\Worker\FiberWorker;

$worker = new FiberWorker('pipeline', $loop);
$channel = new UnbufferedChannel($loop);

$worker->submit(static function () use ($channel): void {
    foreach ([1, 2, 3] as $value) {
        $channel->send($value); // waits for the consumer
    }
    $channel->close();
});

$worker->submit(static function () use ($channel): array {
    $values = [];
    while (($value = $channel->receive()) !== null) {
        $values[] = $value;
    }

    return $values; // [1, 2, 3]
});

$loop->run();
```

`BufferedChannel($loop, capacity)`, `UnbufferedChannel` and
`BroadcastChannel` expose `send()`, `receive()`, the non-blocking
`trySend()` / `tryReceive()` and `close()`. `null` signals a closed channel,
so channel values must never be `null` (ADR-003). Waiting needs a fiber —
tasks of a `FiberWorker` have one; elsewhere an operation that would wait
fails with `ChannelException` (3021 for a full buffer, 3023 otherwise).

## Integrations

| Class | Works with |
|---|---|
| `CacheIntegration` | PSR-16 caches (`getAsync`, `setAsync`, `deleteAsync`, `remember`) |
| `EventDispatchBridge` | PSR-14 dispatchers (`dispatchAsync`) |
| `CircuitBreakerBridge` | A `Contract\Resilience\ManualCircuitBreaker` (e.g. `kariricode/circuit-breaker`); permit acquired before the call, settled when the promise settles or the timeout fires |

## Scheduled Tasks

```php
use KaririCode\Async\Scheduler\TaskScheduler;

$loop->setErrorHandler(static function (\Throwable $error): void {
    error_log($error->getMessage()); // failures of delay(), every() and cron tasks land here
});

$scheduler = new TaskScheduler($loop);
$heartbeat = $scheduler->every(static fn () => $monitor->ping(), 10.0);
$scheduler->delay(static fn () => $cache->warm(), 2.0);
```

`delay()`, `every()` and `CronScheduler` tasks have no promise to reject:
their failures go to the loop's error handler, and without one `run()`
rethrows them. To handle them per scheduler instead, pass
`onError: static fn (\Throwable $error, TaskDescriptor $task) => ...` to the
`TaskScheduler` or `CronScheduler` constructor. A failing `every()` task keeps
its schedule.

## Error Codes

| Code | Exception | Factories |
|---|---|---|
| 3001 | `AsyncException` | `incompatibleIntegration()` |
| 3010 | `PromiseException` | `alreadySettled()` |
| 3011 | `PromiseException` | `notSettled()` |
| 3012 | `PromiseException` | `resolutionCycle()` |
| 3013 | `PromiseException` | `rejectionUnhandled()` |
| 3014 | `AggregateException` | `allRejected()` |
| 3015 | `PromiseException` | `waitWithoutLoop()` |
| 3016 | `PromiseException` | `emptyAggregate()` |
| 3020 | `ChannelException` | `closed()` |
| 3021 | `ChannelException` | `bufferFull()` |
| 3022 | `ChannelException` | `empty()` |
| 3023 | `ChannelException` | `outsideFiber()` |
| 3024 | `ChannelException` | `invalidCapacity()` |
| 3030 | `WorkerException` | `poolExhausted()` |
| 3031 | `WorkerException` | `workerCrashed()` |
| 3032 | `WorkerException` | `alreadyStopped()` |
| 3040 | `TaskException` | `invalidCronExpression()` |
| 3041 | `TaskException` | `schedulerNotRunning()` |
| 3042 | `TaskException` | `executionTimeout()` |

Ranges: 3000–3009 lifecycle and integration, 3010–3019 promises, 3020–3029
channels, 3030–3039 workers, 3040–3049 tasks and scheduling.

## Ecosystem Position

```
kariricode/async ──► kariricode/eventloop    (require)
                 ──► kariricode/async-primitives (require)
kariricode/queue ──► kariricode/async        (suggest: PromiseDispatcher)
```

## Architecture

```
src/
├── Channel/      BroadcastChannel, BufferedChannel, ChannelIterator, UnbufferedChannel
├── Contract/     Awaitable, Channel, Promise, Scheduler, Worker
├── Core/         AggregateException, Deferred, Promise, PromiseAggregator, PromiseInspector
├── Coroutine/    AsyncRunner, GeneratorCoroutine
├── Enum/         PromiseState, TaskPriority, WorkerStatus
├── Exception/    AsyncException, ChannelException, ChannelMisuseException, ChannelStateException, PromiseException, PromiseMisuseException, TaskException, TaskMisuseException, TaskTimeoutException, UnhandledRejectionException, WorkerException, WorkerFailureException, WorkerMisuseException
├── Integration/  ArfaAsyncProcessor, CacheIntegration, CircuitBreakerBridge, EventDispatchBridge
├── Provider/     AsyncServiceProvider
├── Scheduler/    CronScheduler, TaskScheduler
├── ValueObject/  AsyncConfiguration, TaskDescriptor
├── Worker/       FiberWorker, WorkerPool, WorkerTask
```

Design decisions: `docs/adr/`. Specifications: `docs/spec/SPEC-001` … `SPEC-003`.

## Errors

Every exception implements exactly one family of `kariricode/contract`
(Spec V4.3.3 §8.4): `Configuration` (10), `Runtime` (8); codes stay in 3000–3049. Catch the family to
decide a response or a retry: only `Runtime` failures may succeed when
repeated, and the default retry predicate repeats nothing else.

## Development

Tool configuration lives at the repository root (Spec V4.3.3 §31), and every
quality-gate check is a Composer script (§29.1):

```bash
composer install
composer check       # PER-CS, PHPStan max, Psalm level 1, complexity, tests, conformance
composer infection   # mutation testing, MSI >= 80% (needs pcov or xdebug)
composer security    # composer audit --locked
composer sbom        # CycloneDX 1.5 SBOM from composer.lock
```

- `composer.lock` is committed once `kariricode/contract` 2.11, `kariricode/async-primitives` and `kariricode/eventloop` are published; until then Composer cannot resolve them.
- Psalm runs at level 1 against a baseline of 39 known issues
  (`psalm-baseline.xml`); the gate is met when the baseline is empty.
- Types marked `@internal` are implementation details, outside the SemVer promise.
- CI pins every action to a full commit SHA (`.github/workflows/ci.yml`).

## Metrics

Measured on 2026-09-30 (PHP 8.4.23):

| Item | Value |
|---|---|
| Source | 48 files, 3,005 non-blank lines |
| Tests | 642 tests, 2352 assertions |
| Static analysis | PHPStan level max: 0 errors · Psalm level 1: 39 baseline issues |
| Runtime dependencies | `kariricode/async-primitives`, `kariricode/eventloop` |
| Error codes | 19 exception types/factories, range 3000–3049 |

## License

MIT
