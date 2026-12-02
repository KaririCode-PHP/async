# QD-V433: kariricode/async 4.2.0 — compliance with Spec V4.3.3

**Status:** Measured · **Date:** 2026-11-27 · PHP 8.4.28, PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, Eris 1.2.1 (all pinned in `devkit.php`, ADR-009)

Reproduce with `composer check` and `composer security`; each number below
comes from that run. Runtime: kariricode/eventloop 4.2.0,
kariricode/async-primitives 4.1.0, kariricode/contract 2.12.1,
kariricode/exception 2.0.2, psr/clock 1.0.0. The suites also pass with
`composer update --prefer-lowest` (kariricode/contract 2.11.0).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (§29.1)

| Gate | Command | Result |
|---|---|---|
| Style | `composer cs-check` (PER-CS 2.0) | pass: 0 files to fix |
| Static analysis | `composer phpstan` (level max; src, tests, tools) | pass: 0 errors |
| Static analysis | `composer psalm` (errorLevel 1, no baseline) | pass: 0 errors |
| Complexity | `composer complexity` | pass: 158 methods within budget, 0 accepted breaches; cognitive complexity 0 errors |
| Unit and integration | `composer test-unit` | 282 tests, all pass |
| Conformance | `composer test-conformance` | 427 tests, 1262 assertions, all pass |
| Coverage | PHPUnit with pcov | lines 100% (728 of 728), methods 100% (139 of 139) |
| Mutation | `composer mutation` (MSI and covered MSI ≥ 80) | pass: MSI 99.07%, covered MSI 99.07% (643 mutants: 620 killed, 15 timed out, 2 syntax errors, 6 escaped) |
| Security | `composer security` | `composer audit --locked`: 0 advisories (runtime and toolchain); secret scan: clean |
| SBOM | `composer sbom` | CycloneDX 1.5, 5 runtime components |

The property-based tests draw their inputs at random, so the number of
assertions varies from run to run; `ERIS_SEED` reproduces a run.

The soft budget of 10 public methods is exceeded by `Promise` (11): the
contract's four operations, `resolve()` and `reject()`, the constructor
and the four factories of SPEC-001 §3.5.

The 6 escaped mutants are equivalent:

| Mutants | Why they survive |
|---|---|
| `AsyncRunner` returning a yielded promise as is, removed | the promise is then adopted by a resolved one, which settles the same way one tick later |
| the pool's worker ids (`'worker-' . $i` reordered or cut) | the pool's workers are private: their ids are not observable |
| `<` read as `<=` in the least-loaded scan | it changes which of two equally loaded workers takes a task, which nothing outside the pool can see |
| 2 `(int)` casts of `hrtime(true)` removed | `hrtime(true)` is an int on 64-bit PHP; the casts are there for Psalm's strict operands |

## 2. Rules (§29.2), checked by `tests/Conformance`

| Rule | Result |
|---|---|
| One type per file, strict types, namespace | 38 of 38 types |
| Classes final | 29 of 29 classes |
| Exception families (§8.4) | 6 of 6 classes, one family each, on kariricode/exception bases; named constructors only |
| Codes (registry 3000–3049, prefix AS) | 13 codes, unique, in the subsystem ranges of ADR-005; the row in CODE-BLOCKS.md of kariricode/exception |
| No echo of input (E-047) | fixed messages; cron expressions and names through `quote()` |
| Zero-argument getters, setters, magic methods (§18) | 0 (`getIterator()`, required by PHP, excepted) |
| Static or writable public state (§18) | 0 |
| Untyped constants | 0 |
| Time and randomness (§19.2) | "now" from an injected PSR-20 clock; durations and timers on `hrtime()` and the loop; no randomness |
| Error suppression, eval, debug output | 0 |
| Docblocks C1–C5 (§17) | 38 of 38 types; every example parses; types an ADR discusses cite it |
| ADRs with the canonical sections | 9 of 9 |
| Imports (§31) | this package, kariricode/eventloop, kariricode/async-primitives, kariricode/contract, kariricode/exception and PSR-20; PSR-14 and PSR-16 in `Integration/` only (ADR-008) |
| Bare `object` parameters | 1, accepted (§3) |

## 3. Accepted deviations

| # | Item | Reason |
|---|---|---|
| 1 | `@psalm-suppress PropertyNotSetInConstructor` on four virtual properties | they are computed by a get hook and store nothing |
| 2 | `WorkerTask` public and `@internal` | the backlog entry of `WorkerPool`; PHP has no package-private classes |
| 3 | `EventDispatchBridge::dispatchAsync(object $event)` | PSR-14 dispatches any object as an event; the parameter is `EventDispatcherInterface::dispatch()`'s (ADR-008) |

## 4. Open items

1. The release tag is created by the GitHub release form and is not signed
   (§32); signing needs the maintainer's key.
2. Cancellation tokens of kariricode/eventloop are not threaded through
   promises, workers and schedulers (SPEC-001 §13).
3. A rejection that no handler takes is dropped without a report.
