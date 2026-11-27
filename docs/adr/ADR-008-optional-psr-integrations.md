# ADR-008 — Optional PSR Integrations

**Status:** Accepted
**Date:** 2026-11-27

## Context

`Integration\CacheIntegration` wraps a PSR-16 cache and
`Integration\EventDispatchBridge` a PSR-14 dispatcher. Most applications use
neither, and the interface packages would otherwise be in every install.
Static analysis and the tests still need the interfaces.

## Decision

- psr/simple-cache and psr/event-dispatcher are `suggest`ed, not required;
  only the `Integration` namespace imports them.
- `devkit.php` installs them with the toolchain (3.0.0 and 1.0.0), and
  PHPStan and Psalm scan them, as kariricode/cache does for its PSR bridges.
- `EventDispatchBridge::dispatchAsync()` takes a bare `object`, because PSR-14
  dispatches any object as an event; it is the one accepted exception to the
  rule against bare `object` parameters.
- `CacheIntegration`'s writer is `storeAsync()`: Spec V4.3.3 §18 reserves
  `set*` names.

## Consequences

- Using an integration means installing its interface package.
- The analysers check the integrations against the exact interfaces pinned
  in the toolchain.

## Alternatives Considered

- **Require the interface packages.** Rejected: dependencies most users never
  touch.
- **Move the integrations to separate packages.** Rejected for now: two
  classes of a few dozen lines each.

## References

- PSR-14, PSR-16; kariricode/cache ADR-015.
- ADR-009.
- https://www.php-fig.org/psr/psr-14/
