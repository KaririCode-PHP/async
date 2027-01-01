# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `WorkerPool::within()` takes `PoolLimits`. With its `maxBacklog`, `submit()` throws `WorkerCapacityException`
  (3030, `backlogFull()`, `$maxBacklog`) when every slot is in use and so many tasks wait. With its
  `holdUntilSettled`, which `FiberWorker` has too, a task that returns a pending promise keeps its slot until that
  promise settles. Without them a pool works as before.
- `CronExpression::$repeats` and `InvalidSettingException::belowZero()`.

### Fixed

- `CronScheduler` does not run a task twice in a minute that comes again because the clock was set back. It follows
  cron(8): see the README, *Scheduling*, and ADR-007.
- `CacheIntegration::remember()` computes a missing key once while its promise is pending, and gives the outcome to
  every call that misses the key meanwhile.
- `Promise::resolve()` takes an object whose `then()` is private for a plain value. It threw PHP's `Error`.

### Documentation

- SECURITY.md has a section on the supply chain: the runtime dependencies, the locks and
  what CI and a release check.
- The quality record names the correction that Xdebug had when it counted the branches.

### Breaking changes

- `Promise::resolve()` with a promise or a thenable that is still pending decides the outcome: a later `resolve()`
  or `reject()` is ignored, as Promises/A+ §2.3.2.1 asks. Until 6.2.0 it still counted. A program that settled a
  promise early in that way, for example to give up waiting, now uses `PromiseAggregator::race()`.

## [6.2.0] - 2026-12-28

### Fixed

- An exception that left a fiber of your own after `Promise::wait()` was lost:
  no error handler heard of it, and `run()` returned as if nothing had
  happened. It now goes to the loop's error handler, or out of `run()` when
  there is none, as it does after a loop suspension or a channel's
  `receive()`. The tasks of `FiberWorker` and `WorkerPool` reject their
  promise, as before. If a fiber of your application can fail after `wait()`,
  catch the exception in the fiber or set `$loop->handleErrorsWith()`.
- A fiber that left `wait()` because something else was thrown into it is no
  longer resumed when the promise settles later.
- A busy `WorkerPool` started new tasks before the ones that waited, whatever
  their priority: a task submitted just after another one had ended took its
  slot. While new tasks kept coming, an urgent one could wait without end. The
  pool now always starts the most urgent task it has, and of those the oldest.
- A metrics collector that threw once stopped a `WorkerPool`: the promise of
  the task stayed pending, and the tasks that waited did not start. A circuit
  breaker that threw as it recorded an outcome left the promise of
  `CircuitBreakerBridge` pending in the same way. The outcome now arrives in
  both cases, and the exception goes to the loop's error handler, or out of
  `run()` when there is none.
- `CircuitBreakerBridge` took a promise of another library for a result: it
  recorded a success at once, also when the operation failed later, and its
  time limit did not apply. `CacheIntegration::remember()` tried to store the
  promise that its function returned, which only a cache that keeps objects in
  memory can do. Both now wait for any object with a `then()` method.
  `remember()` stores the value when the promise fulfils; until then another call
  for the same key computes it too.
- `CronScheduler` could skip a minute although the loop was free: it planned
  each poll from the one before, so small delays added up, and with a
  `pollIntervalSeconds` of 60 a minute was lost now and then. It now plans each
  poll from the clock and reads it at the start of every minute. A due task
  starts then, no longer up to `pollIntervalSeconds` later.
- A minute, an hour or a day of the week too large for a float (309 digits or more)
  was read as 0, so the cron expression was accepted and its task ran at the wrong
  time. It is refused now (3040), like every other number above the range of its
  field. This is an exception to the compatibility promise of 6.x: see
  *Compatibility* in the README and
  [ADR-007](docs/adr/ADR-007-cron-expressions.md).

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  The other KaririCode packages of the application have to accept 3.0 too, as `kariricode/event-dispatcher`
  does from 5.2.1 on and `kariricode/circuit-breaker` from 5.2.2 on. This package does not require them, so
  name them in the update: `composer update "kariricode/*"`.
- Requires kariricode/eventloop ^6.1, the first version for Exception 3, and kariricode/async-primitives
  ^5.2. The loop of eventloop 6.1 can run again after an exception, so an `every()` task that fails
  without a handler now goes on in the next `run()`; with eventloop 6.0.1 and older it was lost, and the
  loop could use a whole core and never return.
- For the development of this package only: the tests that expect a refusal form the `fail-closed` group, which
  `composer security` runs, and the cognitive complexity of a method is at most 15 by the rule of DevKit
  (Specification 4.10.1, E-099).
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- README, SPEC-001 and the docblocks name more limits: a task that returns a
  pending promise, tasks that wait for each other in one pool, `resolve()` with a
  promise that is still pending, handlers and subscribers that are kept, a
  clock that is set back while cron tasks run, and a `wait()` in the main script
  when another callback fails.
- `WorkerMisuseException` names `shutdown()` for the pool.
- SECURITY.md sets the time in which a confirmed vulnerability is corrected: 7, 30,
  90 or 180 days, by its severity (ASVS 5.0 V15.1.1).

## [6.1.1] - 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [6.1.0] - 2026-12-18

### Added

- `AsyncServiceProvider` is declared under `extra.kariricode.providers` of composer.json,
  so kariricode/framework 6.1 boots it when the package is installed
  (framework ADR-021); an application that builds it with its own
  configuration passes that instance, which takes the place of the
  declared class.

## [6.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: each failure has its own
final class, and the package moves to kariricode/eventloop 6.0. Promises,
channels, workers and the schedulers behave as before.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-011).
  `InvalidSettingException`, `InvalidCapacityException`,
  `InvalidCronExpressionException`, `ResolvedWithItselfException`,
  `WaitWithoutLoopException`, `NothingToAwaitException`,
  `ChannelClosedException`, `ChannelFullException`, `NullSentException` and
  `OutsideFiberException` take the codes that three classes carried, built
  by named constructors that take no text from their callers.
  `InvalidConfigurationException`, `PromiseMisuseException` and
  `ChannelMisuseException` become interfaces of the same names, so a
  `catch` of them keeps working. The README's "Upgrading from 5.x" maps
  every 5.x named constructor.
- **Breaking:** the rules that took text name themselves:
  `InvalidSettingException::belowOne()`, `notPositiveSeconds()`,
  `pollInterval()`, `taskSchedulerBinding()`, `eventLoopBinding()`;
  `InvalidCronExpressionException::fieldCount()`, `fieldSyntax()`,
  `fieldRange()`. The setting, the cron expression and its field, the
  channel method and the capacities are typed data.
- A subscriber to a closed broadcast channel and a sender that waited when
  its channel closed get messages of their own
  (`ChannelClosedException::onSubscribe()`, `whileSending()`); a capacity
  below 1 is no longer repeated in the message (E-047).
- **Breaking:** requires kariricode/eventloop ^6.0.
- The inline overrides of `src/` name the tool limitation they work around
  (E-077); the empty results of `all()` and `allSettled()` and the closing
  of a channel iterator need none.
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The lock moves to kariricode/async-primitives 5.1.1, kariricode/contract
  2.17.1, kariricode/eventloop 6.0.0 and kariricode/exception 2.2.1.

### Added

- `AsyncException`, the marker interface every exception of the package
  implements, with `$errorCode`.
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php` keep
  the exceptions to §8.4 and the test names to §19.8 on every run;
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

### Fixed

- `Contract\Promise` carries its `@api` tier.

## [5.0.0] — 2026-12-17

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Async\Channel\` | `KaririCode\Async\Core\Channel\` |
  | `KaririCode\Async\Coroutine\` | `KaririCode\Async\Core\Coroutine\` |
  | `KaririCode\Async\Scheduler\` | `KaririCode\Async\Core\Scheduler\` |
  | `KaririCode\Async\Worker\` | `KaririCode\Async\Core\Worker\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 14 calls.
- Requires kariricode/async-primitives ^5.0, which moved its folders the
  same way.
- Requires kariricode/eventloop ^5.0, which moved its folders the same
  way.
- **Breaking for implementations:** a container given to
  `AsyncServiceProvider` keeps the parameter names
  `KaririCode\Contract\DI\BindableContainer::bind()` declares: the
  provider calls it with named arguments (§30), and PHP binds a named
  argument by the name the implementation gives. The calls to a PSR-16
  cache in `CacheIntegration` stay positional, since PSR-16 does not
  promise the names of its parameters.
- The lock moves to kariricode/async-primitives 5.0.0,
  kariricode/contract 2.16.1, kariricode/eventloop 5.0.0 and
  kariricode/exception 2.1.12.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.3.0] — 2026-12-13

This package's promises become kariricode/contract's promise port, through
which a package that may not require this one composes them (ADR-010).

### Added
- `Core\PromiseFactory`, kariricode/contract's `Async\PromiseFactory` on one
  event loop: `resolved()` and `rejected()`.
- `AsyncServiceProvider` binds `PromiseFactory` as a singleton on the
  container's loop, and the contract's `Async\PromiseFactory` to the same
  instance.
- ADR-010; SPEC-001 §2, §3.5 and §10; the README's *Promises* section.

### Changed
- `Contract\Promise` extends kariricode/contract's `Async\Promise`. The
  handlers `then()` accepts may return a promise, as the port's do: it was
  adopted already, and the type now says so.
- Requires kariricode/contract `^2.16`; the lock resolves 2.16.0.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #8.

## [4.2.0] — 2026-11-27

First published release. The code is the reviewed 4.2.0 (2026-09-30),
which was delivered but never published, brought to KaririCode Spec V4.3.3
and to kariricode/eventloop 4.2 before publication; the changes below are
relative to it. The earlier history is summarised under "Before
publication".

### Fixed

- **A delivered value was reported as not delivered.** A channel sender
  waiting for a receiver or for room checked `isClosed()` when it resumed,
  so when its value was taken and the channel closed before the sender's
  turn came, `send()` threw "closed" for a value that had been received.
  The receiver now tells the sender whether its value was taken; only a
  sender still waiting at `close()` throws (3020).
- **Null could be sent on a channel.** `send(null)` and `trySend(null)`
  were accepted although null is the close signal, so a receiver or a
  `ChannelIterator` stopped early. Both now throw 3022, and
  `BroadcastChannel::send(null)` throws before any subscriber sees it
  (ADR-003).
- **Combinators returned results in key order.** `all()`, `allSettled()`
  and the reasons of `any()` were sorted with `ksort()`, so string keys came
  back alphabetically. Results keep the input's keys and order.
- **Cron expressions.** `a/n` never matched, day of week 7 (Sunday) never
  matched, and two restricted day fields had to match together instead of
  either one (Vixie cron). Only the number of fields was validated, so
  `61 * * * *`, `MON` or `5-1` were accepted and silently never fired; every
  field is now validated when registered (3040). Expressions are parsed once
  into `CronExpression` instead of at every poll, and a task runs once per
  minute since the epoch rather than per minute of the day (ADR-007).
- **`TaskScheduler` counted refused tasks.** `delay()` and `every()` raised
  `pendingCount` before the loop refused an invalid time, and it never came
  back down. `every()` also accepted an interval of 0, which ran the task on
  every tick; intervals are above 0 (3002).
- **`CircuitBreakerBridge` could leak a permit.** An invalid timeout was
  refused by the loop after the permit was taken, so the breaker never heard
  the outcome. Timeouts are checked in the constructor and before the
  permit (3002).
- **Two schedulers behind one service.** `AsyncServiceProvider` bound the
  `Scheduler` contract and `TaskScheduler` to two instances, with separate
  queues and counts; the contract now resolves the `TaskScheduler`
  singleton. A container binding of the wrong type is refused (3002).
- **Backlog order within a priority.** `SplPriorityQueue` does not keep the
  order of equal priorities; the `WorkerPool` backlog now runs by priority,
  then in submission order.
- **Counts that could never work.** A `WorkerPool` of 0 workers or of 0
  fibers per worker, and a `FiberWorker` of 0 fibers, were accepted and
  never ran a task; a cron poll interval of 0 or below, or above 60 seconds
  (minutes skipped), was accepted too. They throw 3002.
- A yielded `Awaitable` whose `toPromise()` threw escaped from `run()`, or,
  after the first step, left the coroutine pending for ever; the
  coroutine's promise now rejects with the error.

### Changed

These break code written against the reviewed 4.2.0, which was never
published:

- Exceptions extend the kariricode/exception bases with codes from
  `AsCode` (block 3000–3049, prefix AS, ADR-005): `InvalidConfigurationException`,
  `PromiseMisuseException`, `ChannelMisuseException`, `WorkerMisuseException`
  (Configuration), `WorkerCapacityException` and `AggregateException`
  (Runtime, moved to `Exception\`). The abstract `AsyncException`,
  `ChannelException`, `PromiseException`, `TaskException` and
  `WorkerException`, and `ChannelStateException`, `TaskMisuseException`,
  `TaskTimeoutException`, `UnhandledRejectionException` and
  `WorkerFailureException`, are gone. Messages start with `[AS_<code>]` and
  quote what the caller passed. kariricode/exception ^2.0.2 is a runtime
  dependency.
- Codes: sending on a closed channel (3020) and a full buffer outside a
  fiber (3021) are Configuration failures; 3022 now means a null sent (the
  `empty()` it named was never thrown); 3030 is `WorkerCapacityException`;
  3032 is `WorkerMisuseException::stopped()`, for workers and pools; cron
  errors are `InvalidConfigurationException` (3040). The factories nothing
  threw — 3010, 3011, 3013, 3031, 3041 and 3042 — are removed.
- kariricode/eventloop ^4.2: `wait()` in a loop callback outside a fiber
  throws the loop's 2002, and a wait the loop runs out of work for throws
  2003 instead of returning null (ADR-006). The loop's error handler is set
  with `handleErrorsWith()`.
- `CacheIntegration::setAsync()` is `storeAsync()` (Spec V4.3.3 §18).
- `AsyncConfiguration` takes `maxWorkers` and `broadcastBufferCapacity`;
  the unused `defaultChannelBuffer`, `schedulerTickIntervalSeconds` and
  `enableMetrics` are gone.
- `WorkerStatus::Failed`, which nothing set, and `WorkerTask::$enqueuedAt`
  are removed.
- `ArfaAsyncProcessor::executeParallel()` is generic over its input and
  results; `executeSequential()` takes plain callables, whose chained
  signatures no single type states.
- `WorkerPool::shutdown()` no longer stops its workers one by one: the pool
  refuses new tasks itself, and the workers are private to it.
- kariricode/async-primitives ^4.1 and kariricode/eventloop ^4.2.

### Removed

- `psalm-baseline.xml`, `infection.json.dist` and `require-dev`: the
  toolchain comes from `devkit.php` (ADR-009).
- SPEC-002 and SPEC-003, folded into a rewritten SPEC-001.

### Added

- `CronExpression`, public, for checking an expression against a moment.
- ADR-005 to ADR-009, SECURITY.md, CONTRIBUTING.md and a quality report.
- Quality gates through KaririCode Devkit (ADR-009): PHPStan max over src,
  tests and tools, Psalm level 1 with no baseline, complexity budgets,
  mutation testing, a conformance suite, and CI with the actions pinned by
  commit SHA on PHP 8.4 and 8.5.

### Before publication

Delivered as tarballs and never published:

- **Reviewed 4.2.0 (2026-09-30).** `AsyncConfiguration` validated its
  values; `wait()` without a loop threw at once instead of spinning for
  30 s; the unused promise and worker events were removed; getters became
  properties; `AwaitHelper` gave way to `Promise::delay()`,
  `Promise::defer()` and `AsyncRunner::parallel()`; `CircuitBreakerBridge`
  took a `ManualCircuitBreaker` and followed the permit protocol; failures
  of `delay()`, `every()` and cron tasks reached the loop's error handler or
  an `onError` callback; schedulers took a PSR-20 clock; property-based
  tests on Eris.
- **4.1.0 (2026-09-30).** `FiberWorker` ran each task in its own fiber;
  `TaskScheduler::schedule()` applied priorities per batch; channel
  operations that would wait outside a fiber threw 3023.
- **4.0.1 (2026-09-30).** `AsyncRunner` no longer skipped a coroutine's
  first `yield`; `CircuitBreakerBridge` built its `TimeoutException`
  through the factory; PHPStan level 9.
- **4.0.0.** Promises/A+ promises and combinators, generator coroutines,
  CSP channels, fiber workers, task and cron schedulers, and the cache,
  event and circuit-breaker bridges.

[6.0.0]: https://github.com/KaririCode-PHP/async/compare/v5.0.0...v6.0.0
[5.0.0]: https://github.com/KaririCode-PHP/async/compare/v4.3.0...v5.0.0
[4.3.0]: https://github.com/KaririCode-PHP/async/compare/v4.2.0...v4.3.0
[4.2.0]: https://github.com/KaririCode-PHP/async/releases/tag/v4.2.0
