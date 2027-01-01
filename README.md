# KaririCode Async

[![CI](https://github.com/KaririCode-PHP/async/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/async/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/async)](https://packagist.org/packages/kariricode/async)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%202-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Promises, generator coroutines, channels, fiber workers and schedulers, on kariricode/eventloop.

A long-running PHP process often has several things in progress at once: results
that have not arrived, a stage that produces faster than the next one consumes,
a task due every quarter of an hour. This library gives them a form that is easy
to read and to combine, on one event loop. Use it to join the results of several
operations and handle their failures in one place, build a pipeline whose
producer waits for its consumer, limit how many tasks are in flight, or run cron
tasks inside a worker.

It works in any PHP 8.4 process, without a framework, a service or an extension;
Composer brings `kariricode/eventloop`. Tasks take turns on one thread: they do
not run in parallel, and a blocking call still blocks.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Promises](#promises)
- [Channels](#channels)
- [Workers](#workers)
- [Scheduling](#scheduling)
- [Integrations](#integrations)
- [Service provider](#service-provider)
- [Limits](#limits)
- [Errors](#errors)
- [Upgrading from 5.x](#upgrading-from-5x)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

You create one loop and pass it to what needs it. A promise stands for a result
that comes later; a coroutine or a fiber waits for it in code that reads from
top to bottom; channels carry values between fibers; workers limit how many tasks
are in flight; schedulers decide when a task starts. While one task waits, the
loop runs the others.

| You want to | Use | See |
|---|---|---|
| wait for several results, or take the first that works | `PromiseAggregator` | [Promises](#promises) |
| write steps that wait, without nested callbacks | a generator coroutine, or `wait()` in a fiber | [Usage](#usage) |
| keep a fast producer from filling the memory | a buffered channel | [Channels](#channels) |
| send each update to every subscriber | a broadcast channel | [Channels](#channels) |
| run many tasks with a limit, urgent ones first | `WorkerPool` | [Workers](#workers) |
| run a task later, repeatedly or on a cron expression | `TaskScheduler` and `CronScheduler` | [Scheduling](#scheduling) |
| give up on a slow asynchronous operation, and stop calling a service that keeps failing | `CircuitBreakerBridge` | [Integrations](#integrations) |

**Boundaries.** The library coordinates operations; it has no HTTP, database or
file client. An operation gives way to the others only if its client uses the
loop. Tasks live in the memory of one process: to keep a job across a restart or
share it between servers, use
[`kariricode/queue`](https://github.com/KaririCode-PHP/queue). For timers,
streams and signals alone,
[`kariricode/eventloop`](https://github.com/KaririCode-PHP/eventloop) is enough.
Retry delays, timeouts and metrics collectors are in
[`kariricode/async-primitives`](https://github.com/KaririCode-PHP/async-primitives).

## Features

- **Promises.** Promises/A+ chaining, with `wait()` for a fiber or the main
  script. `Deferred` separates the right to settle a promise from the promise,
  and `PromiseInspector` reads its state. [Promises](#promises)
- **Combining results.** All of them, the first to settle, the first to succeed,
  or every outcome; the results keep the keys and order of the input.
  [Promises](#promises)
- **Coroutines.** A generator yields a promise and gets the value, or the
  exception, back at that line; one coroutine can yield another.
  [Usage](#usage)

| Channel | A send waits when | A value goes to |
|---|---|---|
| buffered | the buffer is full | one receiver |
| unbuffered | no receiver is ready | one receiver, directly |
| broadcast | never: a subscriber with a full buffer misses the value | every subscriber |

- **Channels.** The three kinds above, with `foreach` over a channel until it is
  closed and empty, and calls that never wait for code outside a fiber.
  [Channels](#channels)
- **Workers.** `FiberWorker` runs each task in a fiber and refuses a task above
  its limit. `WorkerPool` shares the tasks among several workers and keeps the rest
  in a backlog ordered by priority. [Workers](#workers)
- **Schedulers.** Next tick by priority, after a delay, at an interval, or on a
  five-field cron expression in UTC. The failure of a timed or cron task goes to
  your handler, or to the loop when you gave none. [Scheduling](#scheduling)
- **PSR-16 cache and PSR-14 events.** The call moves to a later tick and returns
  a promise; the call itself still blocks. Each needs its PSR package.
  [Integrations](#integrations)
- **Circuit breaker.** A synchronous or promise-returning operation runs under a
  breaker of `kariricode/contract`, such as the one of
  `kariricode/circuit-breaker`. One that returns a promise also has a time limit.
  [Integrations](#integrations)
- **Pipelines.** Run a list of steps one after the other, or give all of them the
  same input and collect the results. [Integrations](#integrations)
- **Contracts and container.** A package can use promises through
  `kariricode/contract` without requiring this one, and a service provider binds
  the services in a container. [Service provider](#service-provider)
- **Metrics.** The pool counts its tasks and reports how long each one took to a
  collector of `kariricode/async-primitives`. [Workers](#workers)

## Requirements

Requires PHP 8.4. Runtime dependencies: kariricode/eventloop,
kariricode/async-primitives, kariricode/contract, kariricode/exception and
psr/clock. Optional: psr/simple-cache for `CacheIntegration`,
psr/event-dispatcher for `EventDispatchBridge`, and a
`ManualCircuitBreaker` (kariricode/contract) for `CircuitBreakerBridge`.

## Installation

```bash
composer require kariricode/async
```

## Usage

Save this file as `answer.php` in the root of a Composer project and run
`php answer.php`. It needs no service, and prints `42`.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Async\Core\Coroutine\AsyncRunner;
use KaririCode\Async\Core\Promise;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create(); // one per process or worker, passed to what needs it

$answer = AsyncRunner::run(static function () use ($loop): \Generator {
    yield Promise::delay(0.05, $loop);                     // waits without blocking the loop
    $partial = yield Promise::defer(static fn (): int => 20, $loop);

    return $partial + 22;
}, $loop);

$result = $answer->wait(); // in {main}, wait() runs the loop until the promise settles

echo $result, "\n";
assert($result === 42);
```

## Promises

`Promise` follows Promises/A+: `then()`, `catch()` and `finally()` return
new promises, handlers run in deferred callbacks after the current code,
and resolving with a promise or a thenable adopts its state. `Deferred`
keeps the right to settle a promise apart from the promise itself.

```php
use KaririCode\Async\Core\Deferred;
use KaririCode\Async\Core\Promise;
use KaririCode\Async\Core\PromiseAggregator;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create();
$aggregator = new PromiseAggregator($loop);

$profile = new Deferred($loop);
$loop->delay(0.02, static fn () => $profile->resolve('ana'));

$all = $aggregator->all([
    'user' => $profile->promise,
    'orders' => Promise::defer(static fn (): int => 3, $loop),
]);
echo json_encode($all->wait()), "\n"; // {"user":"ana","orders":3}: the input's keys and order

$any = $aggregator->any([
    Promise::rejected(new \RuntimeException('primary down'), $loop),
    Promise::defer(static fn (): string => 'replica', $loop),
]);
echo $any->wait(), "\n"; // replica
```

`race()` settles like the first promise to settle, and `allSettled()`
reports every outcome. `any()` rejects with `AggregateException` (3014),
whose `$reasons` keep the input order, when every promise rejects.

`wait()` depends on where it is called: in a fiber it suspends only that
fiber; in `{main}` it runs the loop until the promise settles; inside a
loop callback, outside a fiber, kariricode/eventloop refuses it (2002); and
a promise without a loop cannot be waited for while pending (3015).

When a fiber of your own fails after a wait, the loop gets the exception: its
error handler (`$loop->handleErrorsWith()`), or without one the caller of
`run()`. The failure of a timed or cron task without an `onError` goes the same
way. While `{main}` waits, `wait()` is what runs the loop, so such an exception
leaves `wait()` although its promise is still pending.

Every `Promise` is kariricode/contract's `Async\Promise`, and
`Core\PromiseFactory` its `Async\PromiseFactory` on one loop, so a package
that may not require this one, such as kariricode/framework for the
pipeline of ARFA 1.3's Algorithm 2, composes these promises through the
contract ([ADR-010](docs/adr/ADR-010-the-contracts-promise-port.md)). The
service provider binds the factory under the contract's name.

## Channels

Channels pass values between fibers, as in Go. `send()` and `receive()`
suspend the calling fiber when they cannot proceed, so they run in a fiber:
a `FiberWorker` task has one.

```php
use KaririCode\Async\Core\Channel\BufferedChannel;
use KaririCode\Async\Core\Channel\ChannelIterator;
use KaririCode\Async\Core\Worker\FiberWorker;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create();
$worker = new FiberWorker('pipeline', $loop);
$orders = new BufferedChannel($loop, capacity: 2);

$worker->submit(static function () use ($orders): void {
    foreach (['A-1', 'A-2', 'A-3', 'A-4'] as $id) {
        $orders->send($id); // waits while the buffer is full
    }
    $orders->close();
});

$shipped = $worker->submit(static function () use ($orders): array {
    $ids = [];
    foreach (new ChannelIterator($orders) as $id) { // until the channel is closed and drained
        $ids[] = $id;
    }

    return $ids;
});

echo implode(' ', $shipped->wait()), "\n"; // A-1 A-2 A-3 A-4
```

Null is the close signal — `receive()` returns it once the channel is
closed and drained — so sending null throws 3022. `UnbufferedChannel`
hands each value from a sender to a receiver directly.
`BroadcastChannel` gives each subscriber a buffer of its own and skips a
subscriber whose buffer is full; `send()` returns how many took the value.
Outside a fiber, `trySend()` and `tryReceive()` never wait.

## Workers

`WorkerPool` gives each task to the worker with the fewest fibers in
flight. When all are full, tasks wait in a backlog, by priority and then in
submission order.

```php
use KaririCode\Async\Core\Worker\WorkerPool;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create();
$pool = new WorkerPool($loop, workerCount: 2, maxFibersPerWorker: 1);
$ran = [];

foreach (['a' => TaskPriority::Normal, 'b' => TaskPriority::Normal, 'c' => TaskPriority::Low, 'd' => TaskPriority::Critical] as $name => $priority) {
    $pool->submit(static function () use ($name, &$ran): void {
        $ran[] = $name;
    }, $priority);
}

$loop->run();
echo implode(' ', $ran), "\n"; // a b d c: a and b take the two slots; Critical leaves the backlog first
```

`WorkerPool::within(new PoolLimits(maxBacklog: 100, holdUntilSettled: true), $loop)`
makes a pool with two limits more. `maxBacklog` is how many tasks may wait:
`submit()` refuses one more (3030), and with 0 none waits. `holdUntilSettled` keeps
the slot of a task that returns a pending promise until that promise settles, so
the limit holds for its operation too; `FiberWorker` has it as well. Do not let
such a task return the promise of another task of the same pool: they would wait
for ever.

`shutdown()` rejects the backlog and refuses new tasks (3032); tasks in
flight finish. A `MetricsCollector` from kariricode/async-primitives,
passed as `metrics:`, receives each task's latency as `async.worker.task`. If
it throws, the task's result still arrives, and the loop gets the exception.

## Scheduling

```php
use KaririCode\Async\Core\Scheduler\TaskScheduler;
use KaririCode\Async\Enum\TaskPriority;
use KaririCode\Async\ValueObject\TaskDescriptor;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create();
$scheduler = new TaskScheduler($loop, onError: static function (\Throwable $error, TaskDescriptor $task): void {
    echo $task->id, ' failed: ', $error->getMessage(), "\n";
});

$scheduler->schedule(static fn () => print "normal\n");
$scheduler->schedule(static fn () => print "critical, queued second, runs first\n", TaskPriority::Critical);
$scheduler->delay(static fn () => throw new \RuntimeException('cache warm-up'), 0.01);

$loop->run();
// critical, queued second, runs first
// normal
// task-1 failed: cache warm-up
```

`schedule()` returns a promise. `delay()` and `every()` return a
`TaskDescriptor` for `cancel()`; their tasks have no promise, so failures
go to `onError` or, without it, to the loop's error handler
(`$loop->handleErrorsWith()`), and without one `run()` rethrows them. With
either handler, a failing `every()` task keeps its schedule. When `run()`
rethrows, the task keeps it too, and the next `run()` goes on with it.

`CronScheduler` runs tasks on five-field cron expressions, read in UTC:

```php
use KaririCode\Async\Core\Scheduler\CronExpression;
use KaririCode\Async\Core\Scheduler\CronScheduler;
use KaririCode\EventLoop\LoopFactory;

$loop = LoopFactory::create();
$cron = new CronScheduler($loop);
$cron->register('*/15 * * * *', static fn () => print "every 15 minutes\n");
$cron->start();
$loop->delay(0.1, static fn () => $cron->stop()); // a worker process would stop it at shutdown
$loop->run();

$weekdayMornings = new CronExpression('30 7 * * 1-5');
var_dump($weekdayMornings->matches(new \DateTimeImmutable('2026-11-27 07:30', new \DateTimeZone('UTC')))); // bool(true): a Friday
```

Each field takes `*`, numbers, ranges `a-b`, steps `*/n`, `a-b/n` and
`a/n`, and comma lists; day of week runs 0–7 with 0 and 7 for Sunday, and
when both day fields are restricted either may match (Vixie cron); `*/2` counts
as restricted. Names such as `MON` are refused (3040); a date that never comes,
such as 30 February, is accepted.

The scheduler reads the clock at the start of each minute, which is when a due
task starts, and every `pollIntervalSeconds` in between (1 by default, at most
60). When the clock is set back by less than three hours, minutes come again, and
as in cron(8) a task at a fixed time does not run in them twice. A task with a `*`
in the minute or the hour follows the new clock, but for the last five minutes in
which it ran. After a longer step every task follows the new clock.

## Integrations

| Class | Runs through promises |
|---|---|
| `CacheIntegration` | a PSR-16 cache: `getAsync()`, `storeAsync()`, `deleteAsync()`, `remember()` |
| `EventDispatchBridge` | a PSR-14 dispatch: `dispatchAsync()` |
| `CircuitBreakerBridge` | an operation, synchronous or returning a promise, under a `ManualCircuitBreaker` |
| `ArfaAsyncProcessor` | pipeline steps: `executeSequential()`, `executeParallel()`, `wrapStep()` |

```php
// illustrative — needs a ManualCircuitBreaker, such as kariricode/circuit-breaker's
use KaririCode\Async\Integration\CircuitBreakerBridge;

// $breaker: a KaririCode\Contract\Resilience\ManualCircuitBreaker, such as kariricode/circuit-breaker's
$bridge = new CircuitBreakerBridge($breaker, $loop, defaultTimeoutSeconds: 2.0);

$rates = $bridge->execute(static fn (): array => ['BRL' => 5.4]); // or a function that returns a promise
echo json_encode($rates->wait()), "\n"; // {"BRL":5.4}
```

The bridge takes a permit before the operation and settles it once: a
success when the value or the returned promise fulfils, a failure when it
throws, rejects or the timeout fires first. While the circuit is open the
promise rejects with the breaker's `CallNotPermittedException` and the
operation does not run. If the breaker throws as it records the outcome, the
promise settles all the same, and the loop gets the exception.

A promise of another library works too, for the bridge as for `remember()`,
which stores the value it fulfils with: any object with a `then()` method
counts as one.

## Service provider

```php
// illustrative — needs your application's container
use KaririCode\Async\Core\Worker\WorkerPool;
use KaririCode\Async\Provider\AsyncServiceProvider;
use KaririCode\Async\ValueObject\AsyncConfiguration;
use KaririCode\EventLoop\Contract\EventLoop;

// $container: a KaririCode\Contract\DI\BindableContainer
$container->instance(EventLoop::class, $loop); // without it the provider binds a loop from LoopFactory
(new AsyncServiceProvider(new AsyncConfiguration(maxWorkers: 8)))->register($container);

$pool = $container->get(WorkerPool::class); // 8 workers on $loop
```

The provider binds `PromiseAggregator`, `WorkerPool`, `TaskScheduler` (also
as the `Scheduler` contract), `CronScheduler`, `ArfaAsyncProcessor` and
`BroadcastChannel` as singletons on the container's loop.

kariricode/framework 6.1 boots `AsyncServiceProvider` without being told: the
package declares it under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads it from the installed
packages. An application that needs another configuration passes its own
instance to `PackageManifest::providers()`, which takes the place of the
declared one.

## Limits

- Everything runs on one thread and one loop: tasks interleave only where a fiber suspends, not in parallel: CPU-bound work blocks every other task.
- A promise cannot be cancelled. When the time limit of `CircuitBreakerBridge` passes, its promise rejects and the operation goes on. The limit does not apply to an operation that blocks: it ends late and counts as a success ([SPEC-001](docs/spec/SPEC-001-async-component.md)).
- A rejection that nobody handles is dropped without a report: add `catch()` to a promise whose failure matters ([ADR-001](docs/adr/ADR-001-independent-promise.md)).
- The backlog of a `WorkerPool` has no size limit unless `PoolLimits` give it a `maxBacklog`, and its tasks are lost with the process.
- A worker or pool counts a task until its function returns. A task that returns a pending promise frees its slot at once, so the limit does not hold for that operation, unless `holdUntilSettled` is true ([ADR-004](docs/adr/ADR-004-worker-pool-strategy.md)).
- A task that waits for another task of the same pool keeps its slot meanwhile, and with `holdUntilSettled` so does one that returns the promise of another task. When such tasks hold every slot, none of them goes on.
- `CronScheduler` does not run a minute that it missed, and every process that starts one runs the tasks ([ADR-007](docs/adr/ADR-007-cron-expressions.md)).
- `CacheIntegration::remember()` computes a missing key once for the calls of one object: another process, or another object over the same cache, computes it too ([ADR-008](docs/adr/ADR-008-optional-psr-integrations.md)).
- A worker-pool task that waits forever keeps its slot; the pool does not time it out ([ADR-004](docs/adr/ADR-004-worker-pool-strategy.md)).
- A closed channel never reopens, so a retry policy must not retry a send to it ([ADR-005](docs/adr/ADR-005-exceptions-and-the-as-block.md)).
- A pending promise keeps every handler added to it, and a `BroadcastChannel` every subscriber until you close or unsubscribe it. In a process that runs for long, do not race each job against one promise that stays pending.
- A promise that can never settle makes `wait()` in the main script throw instead of hanging ([ADR-006](docs/adr/ADR-006-waiting-and-errors-on-eventloop-4-2.md)).

## Errors

Every exception implements `AsyncException` and one family of
kariricode/contract: `Configuration` for a misuse that a retry cannot fix,
`Runtime` for a condition that may pass. Each code of block 3000–3049
(prefix AS, [ADR-005](docs/adr/ADR-005-exceptions-and-the-as-block.md)) has
its own final class, built only by its named constructors, one per rule
([ADR-011](docs/adr/ADR-011-one-class-per-failure.md)); messages start with
`[AS_<code>]`. The interfaces `InvalidConfigurationException`,
`PromiseMisuseException` and `ChannelMisuseException` take the failures of
their codes. What varies is typed data on the failure: `$setting`,
`$capacity`, `$expression` and `$field`, `$operation`,
`$maxConcurrentFibers`, `$maxBacklog`, `$reasons`.

| Code | Exception | Interface | Family | Named constructors | When |
|---|---|---|---|---|---|
| 3002 | `InvalidSettingException` | `InvalidConfigurationException` | Configuration | `belowOne()`, `belowZero()`, `notPositiveSeconds()`, `pollInterval()`, `taskSchedulerBinding()`, `eventLoopBinding()` | a count, interval or timeout out of range, or a container binding of another type |
| 3012 | `ResolvedWithItselfException` | `PromiseMisuseException` | Configuration | `sameObject()` | a promise resolved with itself |
| 3014 | `AggregateException` | — | Runtime | `allRejected()` | every promise of `any()` rejected |
| 3015 | `WaitWithoutLoopException` | `PromiseMisuseException` | Configuration | `pending()` | `wait()` on a pending promise without a loop |
| 3016 | `NothingToAwaitException` | `PromiseMisuseException` | Configuration | `forAny()` | `any([])` |
| 3020 | `ChannelClosedException` | `ChannelMisuseException` | Configuration | `onSend()`, `whileSending()`, `onSubscribe()` | a send on a closed channel, a sender waiting when it closed, a subscriber to a closed broadcast channel |
| 3021 | `ChannelFullException` | `ChannelMisuseException` | Configuration | `withoutFiber()` | a full buffer outside a fiber |
| 3022 | `NullSentException` | `ChannelMisuseException` | Configuration | `reservedForClose()` | null sent |
| 3023 | `OutsideFiberException` | `ChannelMisuseException` | Configuration | `wouldWait()` | an operation that would wait, outside a fiber |
| 3024 | `InvalidCapacityException` | `InvalidConfigurationException` | Configuration | `belowOne()` | a buffer capacity below 1 |
| 3030 | `WorkerCapacityException` | — | Runtime | `atCapacity()`, `backlogFull()` | a worker at its fiber limit, or a pool whose workers and backlog are full |
| 3032 | `WorkerMisuseException` | — | Configuration | `stopped()` | a stopped worker or pool |
| 3040 | `InvalidCronExpressionException` | `InvalidConfigurationException` | Configuration | `fieldCount()`, `fieldSyntax()`, `fieldRange()` | a cron expression without five fields, or a field outside its syntax or range |

## Upgrading from 5.x

6.0.0 gives each failure its own final class (ADR-011) and moves to
kariricode/eventloop 6.0. The codes and the families keep their values.

| 5.x | 6.0 |
|---|---|
| `InvalidConfigurationException::invalidValue($field, $rule)` | `InvalidSettingException::belowOne($setting)`, `notPositiveSeconds($setting)`, `pollInterval()`, `taskSchedulerBinding()`, `eventLoopBinding()` |
| `InvalidConfigurationException::invalidCapacity($capacity)` | `InvalidCapacityException::belowOne($capacity)` |
| `InvalidConfigurationException::invalidCronExpression($expression, $reason)` | `InvalidCronExpressionException::fieldCount()`, `fieldSyntax()`, `fieldRange()` |
| `PromiseMisuseException::resolvedWithItself()` | `ResolvedWithItselfException::sameObject()` |
| `PromiseMisuseException::waitWithoutLoop()` | `WaitWithoutLoopException::pending()` |
| `PromiseMisuseException::nothingToAwait($method)` | `NothingToAwaitException::forAny()` |
| `ChannelMisuseException::closed()` | `ChannelClosedException::onSend()`, `whileSending()`, `onSubscribe()` |
| `ChannelMisuseException::full($capacity)` | `ChannelFullException::withoutFiber($capacity)` |
| `ChannelMisuseException::nullSent()` | `NullSentException::reservedForClose()` |
| `ChannelMisuseException::outsideFiber($operation)` | `OutsideFiberException::wouldWait($operation)` |

- `InvalidConfigurationException`, `PromiseMisuseException` and
  `ChannelMisuseException` are interfaces now, so a `catch` of them keeps
  working; `AsyncException` takes every failure of the package.
- A subscriber to a closed broadcast channel and a sender that waited when
  its channel closed get messages of their own; a capacity below 1 is no
  longer repeated in the message (E-047), it is in `$capacity`.
- `WorkerCapacityException`, `WorkerMisuseException` and
  `AggregateException` keep their names and named constructors.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 2 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 2 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | AS 3000–3049 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 49 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). The 1 type tagged `@internal` is implementation: other packages do not use it, and it may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

6.2.0 makes one exception: a cron expression with a minute, an hour or a day of the week too large for a float (309 digits or more) is refused; the number was read as 0 before ([ADR-007](docs/adr/ADR-007-cron-expressions.md)).

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), with
the configs committed at the root; the package has no `require-dev`, Docker or
Makefile. Install once the release that [ci.yml](.github/workflows/ci.yml) pins
by version and SHA-256, then run the commands below.

```bash
composer install     # the runtime dependencies, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

## Documentation

- [SPEC-001](docs/spec/SPEC-001-async-component.md): the normative behaviour.
- [ADRs](docs/adr/): the decisions behind it.
- [QD-V4110-COMPLIANCE: kariricode/async 6.2.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/async](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/async](docs/quality/QD-V460-COMPLIANCE.md)
- [Quality report](docs/quality/QD-V433-COMPLIANCE.md): the gates and their numbers.
- [CHANGELOG](CHANGELOG.md), [SECURITY](SECURITY.md), [CONTRIBUTING](CONTRIBUTING.md).

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/async/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
