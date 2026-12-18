<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

// ── Exception: InvalidConfigurationException ─────────────────────────
// The package configured wrong (codes 3002, 3024, 3040).
// ─────────────────────────────────────────────────────────────────────

/**
 * The package configured wrong: a setting outside its range, a buffered
 * channel with no room, a cron expression that breaks its rules. The code
 * that configures the package fixes it.
 *
 * Implemented by the final failures InvalidCapacityException (AS_3024),
 * InvalidCronExpressionException (AS_3040), InvalidSettingException
 * (AS_3002). Since 6.0.0 it is an interface: each failure is its own final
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
 *     try { $worker = new FiberWorker(maxConcurrentFibers: $n); } catch (InvalidConfigurationException $e) { exit(78); }
 *
 * References: ADR-002; ADR-007; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface InvalidConfigurationException extends AsyncException {}
