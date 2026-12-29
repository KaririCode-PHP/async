# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 6.x | yes |
| < 6.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/async/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

The package runs inside the application's process, on the application's
loop, and calls the application's callables. Its inputs are the
application's: tasks, values sent on channels, cron expressions, counts,
intervals and timeouts. It reads no data from the network or the disk by
itself; the cache, dispatcher and breaker it bridges are the application's.

| Threat | Defence |
|---|---|
| Resource exhaustion from a burst of tasks | a `FiberWorker` holds at most `maxConcurrentFibers` fibers and refuses more (3030); a `WorkerPool` queues the rest in its backlog, which `shutdown()` empties; buffered channels hold at most their capacity and make senders wait |
| Values a configuration can never serve: 0 workers, 0 fibers, a buffer of 0, a poll interval above 60 seconds, a recurring interval of 0 that runs on every tick | refused when given (3002, 3024); a `BroadcastChannel` checks its buffer at the first `subscribe()` |
| A cron expression that silently never fires | every field is validated when registered, with the field named (3040); a date that never comes, such as 30 February, is accepted |
| A circuit-breaker permit that is never settled, which can hold a half-open breaker for good | the timeout is checked before the permit is taken; the permit is settled exactly once, on the outcome or the timeout, and a late outcome is dropped |
| A waiting fiber resumed with the wrong outcome | a sender learns from the receiver whether its value was taken; resumptions go through the loop's deferred callbacks, never inside another fiber's operation |
| A close signal forged in the data | null is refused as a channel value (3022) |
| Lost failures of tasks nobody awaits | `delay()`, `every()` and cron failures go to `onError` or to the loop's error handler, and without one out of `run()`; an exception that leaves a fiber after `Promise::wait()`, or that a metrics collector or a circuit breaker throws as it records, goes to the loop in the same way |
| Log injection through exception messages | messages are fixed text; values the caller passed go through `quote()` (ADR-005) |
| State shared across requests on persistent runtimes | no static state and no process-wide loop; the provider binds services on the container's loop |

Out of scope, by design:

- Isolation between tasks: they share one process, one thread and one
  loop. A task that blocks without waiting on the loop, or never returns,
  stalls every fiber.
- Cancellation: a timed-out operation is not interrupted, and a promise
  cannot be cancelled (SPEC-001 §13).
- Unhandled rejections: a rejection that no handler takes is dropped, not
  reported. Attach `catch()` to promises whose failure matters.
- Secrets: the package stores no credentials. Values sent on channels or
  passed through the bridges are the application's to protect.

## Supply chain

- Runtime dependencies: `kariricode/eventloop` (the loop that waits),
  `kariricode/async-primitives` (metrics, the system clock and the timeout exception),
  `kariricode/contract` (shared interfaces), `kariricode/exception` (the bases of the
  exceptions) and `psr/clock`. The application installs the packages of the optional
  parts that it uses ([Requirements](README.md#requirements)).
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the
  runtime and the toolchain, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its
  full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## ASVS 5.0 requirement map

The package declares level 1; level 2 rows are listed where the package already
helps. ASVS verifies applications, so each row names what the package does
and what stays with the application; the threat model above gives the
reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V2.2.1 input validation | 1 | counts, intervals, timeouts and buffers that cannot work are refused when given (3002, 3024), the buffer of a `BroadcastChannel` at the first `subscribe()`; every cron field is validated when registered, with the field named (3040); null is refused as a channel value (3022) | check that a cron date can occur | `countsBelowOneAreRefused`, `aConcurrencyBelowOneIsRefused`, `anInvalidExpressionIsRefusedWithTheFieldNamed`, `aBroadcastRefusesNullBeforeAnySubscriberGetsIt` |
| V15.2.2 resource-demanding functionality | 2 | a `FiberWorker` holds at most `maxConcurrentFibers` fibers (16 by default) and refuses more (3030); a `WorkerPool` queues the rest in a backlog that `shutdown()` empties; buffered channels hold at most their capacity | keep tasks from blocking without waiting on the loop: one blocked task stalls every fiber; limit what you submit, because the backlog has no size limit; call `wait()` inside a task, because one that returns a pending promise frees its slot at once | `aBurstOfSubmissionsIsCappedBeforeTheLoopRuns`, `sixteenFibersByDefault`, `aBufferedChannelIsFirstInFirstOutUpToItsCapacity` |
| V16.4.1 log injection | 2 | messages are fixed text; values the caller passed go through `quote()` of the kariricode/exception base, which escapes control characters (ADR-005) | — | `aRefusedExpressionCannotBreakTheLogLine` |
| V16.5.2 external resource failures | 2 | `CircuitBreakerBridge` checks the timeout before taking a permit and settles the permit exactly once, so a timed-out call cannot hold a half-open breaker; a breaker that throws as it records does not keep the outcome from the caller | wrap calls to external resources | `anInvalidTimeoutIsRefusedBeforeAPermitIsTaken`, `aTimeoutIsRecordedOnceAndTheLateOutcomeIsDropped`, `aBreakerThatCannotRecordDoesNotKeepTheOutcome`, `aRejectedAdmissionCarriesTheBreakersRetryAfterAndSkipsTheOperation` |
| V16.5.3 fail securely | 2 | failures of `delay()`, `every()` and cron tasks reach `onError` or the loop, and an exception that leaves a fiber after `Promise::wait()` reaches the loop: its error handler, or the caller of `run()`; a failing task releases its slot; a submission after shutdown is refused | attach `catch()` to promises whose failure matters: an unhandled rejection is dropped | `onErrorReceivesTheFailureAndItsTaskInsteadOfTheLoop`, `delayedTaskFailureReachesTheLoopErrorHandler`, `cronTaskFailureReachesTheLoopErrorHandler`, `aFiberThatFailsAfterAWaitReachesTheErrorHandlerOfTheLoop`, `aFailingTaskRejectsAndReleasesItsSlot` |

Shared state across requests on persistent runtimes: the package declares
no static properties or variables and binds its services on the
container's loop (`declaresNoStaticProperties`,
`servicesAreSingletonsOnTheContainersLoop`).

The tests that inject a fault or an invalid value and expect a refusal form the
`fail-closed` group: `kcode test --group=fail-closed` runs them alone, and
`composer security` includes them.
