# ADR-005 — Exceptions and the AS Code Block 3000–3049

**Status:** Accepted
**Date:** 2026-11-27

## Context

The 4.2 review had an abstract `AsyncException` on `\RuntimeException`, four
abstract family bases with factories and nine concrete classes; codes were
integers in each factory and messages interpolated the caller's values (a
cron expression, a worker id, another exception's message). Eight of its
nineteen factories were never called. KaririCode Spec V4.3.3 §8.4 identifies
a failure by its kariricode/contract family plus a code from the block the
ecosystem registry (kariricode/exception, CODE-BLOCKS.md) gives one package;
E-047 forbids repeating input unquoted in messages.

## Decision

- The registry gives kariricode/async block 3000–3049 under the prefix AS;
  kariricode/exception 2.0.2 lists it, so the constraint is `^2.0.2`. No
  earlier version of this package was published; from 4.2.0 on a code is
  never renumbered or reused. The enum is `AsCode`, after the prefix, as
  kariricode/websocket's `WsCode` (kariricode/async-primitives already has an
  `AsyncCode`).
- Codes, one per outcome:

  | Code | Case | Class (family) | Thrown by |
  |---|---|---|---|
  | 3002 | `InvalidConfiguration` | `InvalidConfigurationException` (Configuration) | configuration values, intervals, timeouts, the provider's bindings |
  | 3012 | `ResolvedWithItself` | `PromiseMisuseException` (Configuration) | a promise resolved with itself (rejects it) |
  | 3014 | `AllRejected` | `AggregateException` (Runtime) | `PromiseAggregator::any()` when every promise rejected |
  | 3015 | `WaitWithoutLoop` | `PromiseMisuseException` (Configuration) | `wait()` on a pending promise without a loop |
  | 3016 | `NothingToAwait` | `PromiseMisuseException` (Configuration) | `any([])` |
  | 3020 | `ChannelClosed` | `ChannelMisuseException` (Configuration) | a send on a closed channel, or a sender waiting when it closed |
  | 3021 | `ChannelFull` | `ChannelMisuseException` (Configuration) | `send()` on a full buffer outside a fiber |
  | 3022 | `NullSent` | `ChannelMisuseException` (Configuration) | null sent (ADR-003) |
  | 3023 | `OutsideFiber` | `ChannelMisuseException` (Configuration) | any other wait outside a fiber |
  | 3024 | `InvalidCapacity` | `InvalidConfigurationException` (Configuration) | a buffered channel below capacity 1 |
  | 3030 | `WorkerAtCapacity` | `WorkerCapacityException` (Runtime) | `FiberWorker::submit()` at its maximum |
  | 3032 | `WorkerStopped` | `WorkerMisuseException` (Configuration) | a submission after `stop()` or `shutdown()`, and a backlog at shutdown |
  | 3040 | `InvalidCronExpression` | `InvalidConfigurationException` (Configuration) | `CronExpression` and `CronScheduler::register()` |

- Six final classes on the kariricode/exception bases, built by named
  constructors only. `AggregateException` carries the reasons in input order
  and chains the first. Messages are fixed text; a cron expression or a name
  goes through `quote()`.
- The unused factories are gone: already settled, not settled, unhandled
  rejection, empty channel, worker crashed, scheduler not running, task
  timeout, incompatible integration.

## Consequences

- Handlers branch on `$e->errorCode` (an `AsCode`) or the family.
- Codes are stable API; a new one takes the next free number in its range.
- The AS row in CODE-BLOCKS.md moves from "claimed" to "released" with this
  release.

## Alternatives Considered

- **Keep the abstract bases with factories.** Rejected: the family is what
  callers map, and kariricode/exception already provides the bases.
- **A closed channel as a Runtime failure (the 4.2 review).** Rejected: a
  closed channel never reopens, so a retry policy must not retry it.
- **Name the enum `AsyncCode`.** Rejected: two `AsyncCode` enums in one stack.

## References

- KaririCode Spec V4.3.3 §8.4, E-047; kariricode/exception CODE-BLOCKS.md.
- ADR-002, ADR-004, ADR-007.
- https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md

## Amendment — 6.0.0 (2026-12-18)

ADR-011 gives each code its own final class: three of the six exceptions of
this record become interfaces of the same names, and a marker interface,
`AsyncException`, takes every failure. The block, its codes, the families
and the rule that messages quote what they name stay as this record
decided.
