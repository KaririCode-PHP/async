# ADR-011 — One Final Class per Failure

**Status:** Accepted (amends ADR-005)
**Date:** 2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a final class on
the base of its family; its private constructor fixes the code; each
public static named constructor states one rule and takes no text from its
caller. The family follows who can fix the failure (E-075, E-076).

Async 5.0.0 kept six classes for thirteen codes (ADR-005).
`InvalidConfigurationException` carried 3002, 3024 and 3040 and took the
rule as text twice (`invalidValue($field, $rule)`,
`invalidCronExpression($expression, $reason)`); `ChannelMisuseException`
carried 3020 to 3023 and `PromiseMisuseException` 3012, 3015 and 3016. A
closed channel answered a new subscriber with the text of a send.

## Decision

- **One final class per code.** `InvalidSettingException` (3002),
  `ResolvedWithItselfException` (3012), `AggregateException` (3014),
  `WaitWithoutLoopException` (3015), `NothingToAwaitException` (3016),
  `ChannelClosedException` (3020), `ChannelFullException` (3021),
  `NullSentException` (3022), `OutsideFiberException` (3023),
  `InvalidCapacityException` (3024), `WorkerCapacityException` (3030),
  `WorkerMisuseException` (3032) and `InvalidCronExpressionException` (3040),
  each with a private constructor that fixes its code.
- **No text from callers.** Each rule is a named constructor:
  `InvalidSettingException::belowOne()`, `notPositiveSeconds()`,
  `pollInterval()`, `taskSchedulerBinding()` and `eventLoopBinding()`;
  `InvalidCronExpressionException::fieldCount()`, `fieldSyntax()` and
  `fieldRange()`; `ChannelClosedException::onSend()`, `whileSending()` and
  `onSubscribe()`. The setting, the cron expression and its field, the
  channel method, the capacities are typed data. A capacity below 1 is no
  longer repeated in the message (E-047).
- **Interfaces keep the 5.x names.** `InvalidConfigurationException`
  (3002, 3024, 3040), `ChannelMisuseException` (3020 to 3023) and
  `PromiseMisuseException` (3012, 3015, 3016) become interfaces, so a
  `catch` of them keeps working. A marker interface, `AsyncException`,
  takes every failure of the package and exposes `$errorCode`; it replaces
  nothing, since the abstract class of that name was removed before 4.2.0.
- **The families stay as ADR-005 set them.** A worker at its limit stays a
  Runtime failure: it is capacity the process lacks, which
  kariricode/contract keeps out of ResourceExhausted, the family of a quota
  set for the caller.

## Consequences

- A handler reads the class and its data, or catches an interface as
  before; each rule has one wording, written once in its class.
- A major release: the named constructors change, and a subscriber to a
  closed broadcast channel and a sender that waited get messages of their
  own. The README's "Upgrading from 5.x" maps every 5.x named constructor.

## Alternatives Considered

- **Keep the six classes.** Rejected: §8.4 gives each code its class, and
  two named constructors took their rule as text.
- **A worker at its limit as ResourceExhausted.** Rejected: that family is
  a quota set for the caller, which an edge answers with 429, and
  kariricode/contract names a full pool as Runtime.

## References

- KaririCode Specification 4.8.1 §8.4; errata E-047, E-073 to E-076.
- ADR-002, ADR-003, ADR-004, ADR-005, ADR-007.
