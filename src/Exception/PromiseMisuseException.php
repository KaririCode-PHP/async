<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

// ── Exception: PromiseMisuseException ────────────────────────────────
// A promise used against its rules (codes 3012, 3015, 3016).
// ─────────────────────────────────────────────────────────────────────

/**
 * A promise used against its rules: resolved with itself, waited for
 * without a loop, or an aggregation of no promise.
 *
 * Implemented by the final failures NothingToAwaitException (AS_3016),
 * ResolvedWithItselfException (AS_3012), WaitWithoutLoopException
 * (AS_3015). Since 6.0.0 it is an interface: each failure is its own final
 * class (ADR-011), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Deferred;
 * use KaririCode\Async\Exception\AsCode;
 * use KaririCode\Async\Exception\PromiseMisuseException;
 *
 * try {
 *     (new Deferred())->promise->wait();
 * } catch (PromiseMisuseException $refused) {
 *     assert($refused->errorCode === AsCode::WaitWithoutLoop);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-001; ADR-006; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface PromiseMisuseException extends AsyncException {}
