# QD-V4110-COMPLIANCE: kariricode/async

Quality record of version 6.2.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`1ffe8bf07`](https://github.com/KaririCode-PHP/async/commit/1ffe8bf077e4675ea3bde1c1f16d4af3b6c14285),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 2; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 96 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 185 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 50 files, 0 findings, 0 accepted | pass |
| Instruction counts | `kcode perf:cachegrind` | required on the request path or with a stated performance number (§13.4) | none declared: the README states no performance number, and an application runs promises, channels and workers in a worker process or for the concurrent work of some requests, not for every request (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 886 tests, 3,634 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (798 of 798), domain 100.00% (589 of 589); branches: 99.59% (482 of 484), domain 99.50% (395 of 397); counted on a copy of `src/` in which the 3 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 742 mutants, 13 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 559 tests, 1,767 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 67 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 53 run, 4 illustrative | pass |

## Reproduction

[CI run 52431243916](https://github.com/KaririCode-PHP/async/actions/runs/52431243916) ran every check above except coverage,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`51cd62ce3ba249607fbe0e8c14cd3cf8ff4f5774`. The reviewer is an AI agent (Claude) that wrote
the correction of the cron numbers (commit `51cd62ce3`; the coordinating agent read it line by line
before it went in) and the wording of the corrections it asked for, and none of the other changes.
Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read every change since the earlier one, the whole README, SECURITY.md, ADR-007 and the 6.2.0 section of the changelog against the code. It had these texts corrected: the one refusal that is new in 6.2.0 is named as an exception to the compatibility promise in the README, the changelog and ADR-007, the versions of the event dispatcher and the circuit breaker that go with the new requirement are named, the changelog says what changed in remember() for a cache that keeps objects, and the documents say that a minute runs again when the clock is set back to it and when a waiting task takes a slot that has become free. |
| G3: a manual review for P0 issues | Accepted, no P0 | The findings of the earlier review are gone, and the tests of each correction fail without it. In 20,000 random programs each of more than 37,000 exceptions that left a fiber after wait() was reported exactly once. In 9,000 more a busy pool kept its limit, its order and every promise, also when a collector threw. In simulated time, with late timers and an uneven clock, each cron task ran once in every due minute. Another 9,000 ordinary programs gave the results of 6.1.1 on the same event loop. This review found one regression on the way, cron numbers with many leading zeros and very long steps that were refused, and had it corrected with a test. |
| G4: the declared levels have evidence | Accepted | This review checked every row of the ASVS 5.0 map in SECURITY.md, declared at level 1, against the code: they hold as written, the tests they name exist, and the 67 tests of the refusals pass. ARFA 1.3 level 2 asks for promises that are composed on a loop that does not block; the tests of the promises, their combinators and the pipeline steps pass, and so do the conformance tests, which check the other rules and the declarations in composer.json. |

The decision covers the commits after that revision as well: they add 15 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review ran on Linux with PHP 8.4.21. It did not repeat the static analysis of the whole library, mutation testing or the instruction count. Long runs of the cron scheduler were simulated; on the real clock this review saw only single minutes begin. Five follow-up points are kept in a public issue; none is new in 6.2.0, and the one about the cache names a case that changed.
