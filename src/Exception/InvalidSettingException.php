<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidSettingException ───────────────────────────────
// A setting outside its range (code 3002).
// ─────────────────────────────────────────────────────────────────────

/**
 * A setting of a worker, a scheduler, a bridge or the container bindings
 * outside its range. The code that configures the package fixes it, so the
 * family is Configuration (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3002
 * (AsCode::InvalidConfiguration). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * InvalidConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Worker\FiberWorker;
 * use KaririCode\Async\Exception\InvalidSettingException;
 * use KaririCode\EventLoop\LoopFactory;
 *
 * try {
 *     new FiberWorker('importer', LoopFactory::create(), maxConcurrentFibers: 0);
 * } catch (InvalidSettingException $refused) {
 *     assert($refused->setting === 'maxConcurrentFibers');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidSettingException extends ConfigurationException implements InvalidConfigurationException
{
    /** The setting, as this package names it. */
    public private(set) string $setting = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::InvalidConfiguration, message: $message);
    }

    /** A count of workers, fibers or buffered values below 1. */
    public static function belowOne(string $setting): self
    {
        $failure = new self('Invalid async configuration: ' . self::quote($setting) . ' must be 1 or more.');
        $failure->setting = $setting;

        return $failure;
    }

    /** A limit that may be 0, and is negative. */
    public static function belowZero(string $setting): self
    {
        $failure = new self('Invalid async configuration: ' . self::quote($setting) . ' must be 0 or more.');
        $failure->setting = $setting;

        return $failure;
    }

    /** An interval or a timeout that is zero, negative, infinite or NAN. */
    public static function notPositiveSeconds(string $setting): self
    {
        $failure = new self('Invalid async configuration: ' . self::quote($setting) . ' must be a finite number of seconds above 0.');
        $failure->setting = $setting;

        return $failure;
    }

    public static function pollInterval(): self
    {
        $failure = new self('Invalid async configuration: "pollIntervalSeconds" must be above 0 and at most 60.');
        $failure->setting = 'pollIntervalSeconds';

        return $failure;
    }

    public static function taskSchedulerBinding(): self
    {
        $failure = new self('Invalid async configuration: the container binding of TaskScheduler must resolve to a KaririCode\\Async\\Core\\Scheduler\\TaskScheduler.');
        $failure->setting = 'TaskScheduler binding';

        return $failure;
    }

    public static function eventLoopBinding(): self
    {
        $failure = new self('Invalid async configuration: the container binding of EventLoop must resolve to a KaririCode\\EventLoop\\Contract\\EventLoop.');
        $failure->setting = 'EventLoop binding';

        return $failure;
    }
}
