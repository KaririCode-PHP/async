# ADR-007 — Cron Expressions

**Status:** Accepted (amended 2026-12-28 and 2027-01-01)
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

## Amendment — very long numbers, and polls by the clock (2026-12-28)

- PHP converts digits too large for a float (309 or more) to 0. `CronExpression`
  therefore accepted such a minute, hour or day of the week, and its task ran at the
  wrong time. Since 6.2.0 the parser converts only the first nine digits after the
  leading zeros: a longer number stays above every field, so it is refused with
  3040, and as a step it leaves only the first value. Every other expression is read
  as before. To refuse this one within 6.x is an exception to KaririCode
  Specification 4.11.0 §32.3; the result it replaces was wrong.
- Each poll plans the next one by the clock: after `pollIntervalSeconds`, or when
  the next minute begins if that is earlier. Until 6.1.1 it came
  `pollIntervalSeconds` after the last one, so small delays added up, and with an
  interval close to 60 seconds a minute was skipped now and then. A due task now
  starts when its minute begins.

## Amendment — a clock that is set back (2027-01-01)

Until 6.2.0 the scheduler compared a minute only with the last one it checked.
When the clock went back by two seconds just after a minute began, the tasks of
that minute and of the one before ran twice. Since 7.0.0 each task keeps the last
minute in which it ran, and cron(8) gives the rules: below three hours a task at a
fixed time does not run again in the minutes that come again, and one with a `*`
in the minute or the hour follows the new clock; from three hours on the clock was
wrong before, and every task follows the new one. One rule is ours: a task with a
`*` does not run again within five minutes of its last run, because cron(8) sleeps
until the next minute and never sees a step of seconds, and a poll does.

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
