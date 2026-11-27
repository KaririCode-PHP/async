# ADR-007 — Cron Expressions

**Status:** Accepted
**Date:** 2026-11-27

## Context

The 4.2 review checked only that an expression had five fields, then read
each field with `(int)`: `abc` became 0 and fired every hour at minute 0,
`60` never matched, `*/0` and `5-2` were accepted silently. It required both
day fields to match, where cron runs a job when either restricted day field
matches, and it rejected 7 for Sunday. It deduplicated by minute of the day,
so the same minute on another day could be taken for one already checked.

## Decision

- `CronExpression` parses an expression once: five fields, each `*`, a
  number, `a-b`, `*/n`, `a-b/n` or `a/n`, and lists of those; values within
  the field's range, ranges that go up, steps of 1 or more; 7 is Sunday.
  Anything else throws `InvalidConfigurationException` 3040 naming the
  field. Names (MON, JAN) and the `?`, `L`, `W` extensions are not supported.
- When both day of month and day of week are restricted, a day matches if
  either does (Vixie cron); otherwise both must.
- `CronScheduler` evaluates in UTC, at most once per minute since the Unix
  epoch, polling every `pollIntervalSeconds` (above 0, at most 60). A minute
  the loop was too busy to poll is not caught up.

## Consequences

- A mistyped expression fails at `register()` with the field named, instead
  of firing at the wrong times.
- Schedules written for local time must be converted to UTC.

## Alternatives Considered

- **A cron library dependency.** Rejected: the subset needed is a page of
  code, and the package keeps its dependency list short.
- **Catch up missed minutes.** Rejected: after a long stall it would run a
  burst of overdue jobs at once; callers who need that keep their own
  ledger.
- **The clock's own time zone.** Rejected: an injected clock's zone would
  silently move every schedule.

## References

- crontab(5).
- ADR-005.
- https://man7.org/linux/man-pages/man5/crontab.5.html
