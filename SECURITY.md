# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 4.x | yes |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/async/security/advisories/new),
or by e-mail to walmir.silva@kariricode.org. Please do not open a public
issue.

## Threat model

The package runs inside the application's process, on the application's
loop, and calls the application's callables. Its inputs are the
application's: tasks, values sent on channels, cron expressions, counts,
intervals and timeouts. It reads no data from the network or the disk by
itself; the cache, dispatcher and breaker it bridges are the application's.

| Threat | Defence |
|---|---|
| Resource exhaustion from a burst of tasks | a `FiberWorker` holds at most `maxConcurrentFibers` fibers and refuses more (3030); a `WorkerPool` queues the rest in its backlog, which `shutdown()` empties; buffered channels hold at most their capacity and make senders wait |
| Values a configuration can never serve: 0 workers, 0 fibers, a buffer of 0, a poll interval that skips minutes, a recurring interval of 0 that runs on every tick | refused at construction (3002, 3024) |
| A cron expression that silently never fires | every field is validated when registered, with the field named (3040) |
| A circuit-breaker permit that is never settled, which can hold a half-open breaker for good | the timeout is checked before the permit is taken; the permit is settled exactly once, on the outcome or the timeout, and a late outcome is dropped |
| A waiting fiber resumed with the wrong outcome | a sender learns from the receiver whether its value was taken; resumptions go through the loop's deferred callbacks, never inside another fiber's operation |
| A close signal forged in the data | null is refused as a channel value (3022) |
| Lost failures of tasks nobody awaits | `delay()`, `every()` and cron failures go to `onError` or to the loop's error handler, and without one out of `run()` |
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

## ASVS 5.0, level 1

The relevant requirements are resource management (bounded fibers,
bounded buffers, refused configurations that cannot work), error handling
and logging that does not lose or inject (failures routed to a handler,
fixed messages with quoted values), and safe use of shared state (no
static state, no process-wide loop); the threat model above maps them.
