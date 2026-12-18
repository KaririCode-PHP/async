# QD-V480-COMPLIANCE: kariricode/async

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `ba69cce9913a8bea6e4a0ca3d12607aa63980e30`
(2026-12-18), [run 50256655270](https://github.com/KaririCode-PHP/async/actions/runs/50256655270), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.0.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 2; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 95 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 181 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 50 file(s) in 35 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `kcode perf:cachegrind` | the declared benchmarks against their baseline | none declared: the README states no performance number, and the component is not on the request path: an application runs promises, channels and workers in a worker process, or for the concurrent work of some requests, not for every request it serves (E-078) | not applicable |
| Unit tests | `composer test` | every suite passes; failOn* set | 855 tests, 3476 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 6 escaped (equivalent, below) | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 8 examples: 6 passed, 0 failed, 2 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty.

## Equivalent mutants

| Mutant | Why no test can kill it |
|---|---|
| `AsyncRunner.php:114`, the `return` of a yielded promise removed | The promise then goes through `Promise::resolved()`, which adopts its state: the coroutine resumes with the same value or reason, only through one more promise |
| `WorkerPool.php:83`, the concatenation of a worker id (two mutants) | The ids of the pool's workers are not observable outside the pool |
| `WorkerPool.php:132`, `<` to `<=` in the least loaded worker | On a tie either least loaded worker serves the task; nothing outside the pool tells them apart |
| `WorkerPool.php:148` and `:205`, the `(int)` cast of `hrtime(true)` removed | On a 64-bit PHP `hrtime(true)` already returns an int |

## Reproduction

CI repeats every row above on each push to `main` and on each pull request ([run 50256655270](https://github.com/KaririCode-PHP/async/actions/runs/50256655270)).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
| Dependency review in CI needs the repository's dependency graph | author |
