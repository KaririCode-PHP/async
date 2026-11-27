# Changelog

All notable changes to this package are documented here. The format
follows Keep a Changelog 1.1 and the package uses Semantic Versioning.

## [4.2.0] — 2026-09-30

### Changed (breaking for code that relied on silent failures)
- **Breaking:** `AsyncConfiguration` rejects illegal values with `InvalidConfigurationException`
  (Configuration family, 3002): it accepted zero workers, a negative channel buffer and a non-positive tick.
- Property-based tests (Spec V4.3.3 §19.3) run on Eris (`giorgiosironi/eris`, require-dev only, §19.6);
  each property runs over generated inputs, shrinks a failure to its smallest counterexample, and
  `ERIS_SEED` reproduces a run. Properties: `BufferedChannel` is first-in first-out within its capacity and refuses
  when full; `AsyncConfiguration` exists only with legal values.
- **Breaking:** `Promise::wait()` on a pending promise without a loop throws `PromiseException` (3015) at once;
  it used to spin for 30 s first, although nothing could settle the promise meanwhile. The unused
  `AsyncConfiguration::$promiseWaitTimeoutSeconds` is gone.
- **Breaking:** the `Event` classes (`PromiseFulfilled`, `PromiseRejected`, `TaskScheduled`,
  `WorkerStatusChanged`) are removed: nothing dispatched them, and emitting promise events through
  `EventDispatchBridge`, itself promise-based, would recurse. Scheduler and worker events can return with an
  optional PSR-14 dispatcher once something consumes them.
- Contract interfaces and stateful classes state their non-obvious preconditions and thread-safety
  (Spec V4.3.3 §17, C2), read from the code: `BroadcastChannel` drops a value for a subscriber whose buffer
  is full, each `GeneratorCoroutine::toPromise()` starts a new run, `FiberWorker` refuses work past
  `maxConcurrentFibers`. `DocumentationConformanceTest` checks both paragraphs.
- `AsyncServiceProvider::register()` binds `EventLoop::class` when the container has none, so the loop its
  services use is one the application can reach and run; it used to be a private loop nothing ran.
- Every public class and interface carries an `Example:` (Spec V4.3.3 §17, C4). `ExampleConformanceTest`
  checks that each example parses and that every class it imports exists. It caught `GeneratorCoroutine`'s
  example, which used `yield` outside a function, a variable missing from `use ()`, and `fromArray()`, an
  antipattern the Spec prohibits.
- The public API is everything not marked `@internal`; internal types are implementation details outside the
  semantic-versioning promise. Types an accepted ADR discusses reference it (Spec V4.3.3 §17, C5), checked by
  `DocumentationConformanceTest`.
- Every type whose code writes, publishes events or metrics, schedules work, blocks or touches process
  state, and every contract interface with operations, documents it in a "Side effects:" paragraph
  (Spec V4.3.3 §17, criterion C3); `DocumentationConformanceTest` enforces it.
- `ClockAndRandomnessConformanceTest` (Spec V4.3.3 §19.2): code reads "now" only through an injected
  PSR-20 clock and randomness only through `Random\Randomizer`; `hrtime()` stays for durations, deadlines
  and timers, which need a monotonic clock that PSR-20 does not provide.
- `CronScheduler` and `TaskScheduler` take a PSR-20 clock (schedules are testable at any
  minute); `Promise::wait()` and `WorkerPool` measure with `hrtime()`.
- `AsyncServiceProvider` falls back to a loop it creates and owns, never a process-wide one.
- **Breaking:** `Deferred::$promise` replaces `promise()`, and `Channel` extends `\Countable`.
- **Breaking:** getters became properties (Spec V4.3.3: no getters without hooks).
  Interfaces declare `Promise::$state`, `Worker::$id` / `$status` and
  `Scheduler::$pendingCount`; `WorkerPool`, `FiberWorker`, the channels and
  `AggregateException::$reasons` expose `public readonly`, `private(set)` or hooked
  properties; `AsyncServiceProvider::$factories` replaces `getFactories()`.
- **Breaking:** `AwaitHelper` is gone (no Helper classes; named constructors instead):
  `Promise::delay()`, `Promise::defer()` and `AsyncRunner::parallel()`.
- **Breaking:** `CircuitBreakerBridge` takes a `Contract\Resilience\ManualCircuitBreaker`
  instead of any object with `execute()`, and follows the permit protocol: the permit is
  acquired before the operation and settled once, when its value or promise settles or the
  timeout fires. Before, an operation returning a promise was recorded as a success at once,
  even if the promise rejected later. A rejected admission rejects with the breaker's
  `CallNotPermittedException`; `getState()` is replaced by `isOpen()`.
- Code 3001 (`incompatibleIntegration`) and `AsyncMisuseException` are retired: the type
  system now rejects an incompatible breaker.
- Every exception implements one `kariricode/contract` 2.11 family. `AsyncException`,
  `ChannelException`, `PromiseException`, `TaskException` and `WorkerException` are abstract;
  their factories (unchanged) return `*MisuseException` (Configuration) or the Runtime
  subclass (`ChannelStateException`, `UnhandledRejectionException`, `TaskTimeoutException`,
  `WorkerFailureException`).
- `AsyncServiceProvider` implements `Contract\DI\ServiceProvider`: `register()` binds every
  factory as a singleton on the container's `EventLoop`. `kariricode/contract` ^2.11 is a
  runtime dependency.
- `AsyncRunner` drives coroutines through one `step()` with the action passed explicitly
  instead of flag arguments (§13); no public API change.
- `composer complexity` exempts constructors of readonly DPO/VO classes from the parameter
  budget and counts a flat `switch`/`match` once (Spec V4.3.3 §5.1, §13, E-025).
- Tooling follows Spec V4.3.3 §29.1, §31 and §32, replacing the Devkit-only setup of
  the previous delivery: root configuration (PHPUnit, PHPStan `max`, Psalm level 1,
  Infection, PHP CS Fixer), quality-gate Composer scripts, `tools/complexity.php`
  (§13 budgets), `tools/sbom.php` (CycloneDX 1.5), CI with SHA-pinned actions,
  `composer.lock` versioned and export-ignored, `extra.asvs` declared (G4).
- PER Coding Style 2.0 applied; `#[\Override]` on every overriding method.
- `CronScheduler` field matching split into segment/step helpers (complexity budget).
- Failures of `TaskScheduler::delay()`, `TaskScheduler::every()` and `CronScheduler` tasks
  are no longer discarded. They reach the event loop's error handler
  (`EventLoop::setErrorHandler()`); without one, `run()` rethrows them. A failing `every()`
  task keeps its schedule.

### Added
- Optional `onError` constructor argument on `TaskScheduler` and `CronScheduler`,
  receiving the failure and its `TaskDescriptor`.
- Tests for failure routing of delayed, recurring and cron tasks.

## [4.1.0] — 2026-09-30

### Changed
- Exceptions are created only through factories (Spec V4.0), guarded by a conformance test:
  `ChannelException::invalidCapacity()` (3024) replaces `InvalidArgumentException` in the
  `BufferedChannel` constructor — **callers catching `InvalidArgumentException` must catch
  `ChannelException`**; `PromiseException::waitWithoutLoop()` (3015),
  `PromiseException::emptyAggregate()` (3016) and `AggregateException::allRejected()` (3014).
- `FiberWorker` runs each task in its own Fiber, as ADR-004 specifies; tasks can block
  on channels and EventLoop suspensions while other tasks run. The concurrency slot is
  reserved at `submit()`, so bursts within one tick are capped.
- `TaskScheduler::schedule()` applies `TaskPriority`: the tasks queued before a tick run
  by priority, in submission order within a priority; tasks they schedule form the next
  batch, so nothing starves.
- Channel operations that must wait outside a fiber throw
  `ChannelException::outsideFiber()` (3023) instead of a bare `LogicException`.

### Added
- Integration tests for `FiberWorker` (fibers, channel hand-off, suspensions, caps) and
  priority tests for `TaskScheduler`.


## [4.0.1] — 2026-09-30

### Added
- `README.md` in the canonical format; every code example was executed before publication.
- Integration tests for `CircuitBreakerBridge` (result, timeout, incompatible breaker).

### Fixed
- `AsyncRunner` skipped a coroutine's first `yield` (it started the generator
  with `send()`); it now starts from `current()`.
- Tests configured return values on `void` methods.
- `CircuitBreakerBridge` built `TimeoutException` through its private constructor, so a
  timed-out operation surfaced as `Error`; it uses `TimeoutException::exceeded()`.

### Changed
- PHPStan level 9 clean (47 findings): generic types on `Deferred`/`Promise` across the
  package, `@template` on the `schedule()`/`submit()` implementations, and phpdoc
  corrections. `AwaitHelper::parallel()` and `ArfaAsyncProcessor::executeParallel()` are
  documented as `Promise<array<int|string, mixed>>`: results keep the input keys.
- `CircuitBreakerBridge` checks in its constructor that the breaker exposes `execute()`
  (`AsyncException::incompatibleIntegration()`, 3001) instead of failing on first use, and
  drops an outcome that arrives after the timeout explicitly (previously it relied on
  `Deferred` ignoring a second settlement; behaviour unchanged, now covered by a test).
- `AggregateException` receives its reasons as a list ordered by input key, as its
  constructor declares.
- Channel template docs state the null-sentinel rule in prose; PHPStan does not support
  `non-null` as a template bound.
- Tooling through `kariricode/devkit`; `@package`/`@author`/`@license` tags
  removed; the base exception lists the ecosystem error-code map.
- Stray `tasks/` and empty `stubs/` removed from the package.
- Channel close checks and the worker running check go through methods (static-analysis
  findings; no behaviour change).
