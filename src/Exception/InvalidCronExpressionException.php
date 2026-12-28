<?php

declare(strict_types=1);

namespace KaririCode\Async\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidCronExpressionException ────────────────────────
// A cron expression that breaks its rules (code 3040).
// ─────────────────────────────────────────────────────────────────────

/**
 * A cron expression without five fields, or with a field that breaks its
 * syntax or its range.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-011): a kariricode/contract Configuration failure, code AS_3040
 * (AsCode::InvalidCronExpression). Its private constructor fixes the code;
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
 * use KaririCode\Async\Core\Scheduler\CronExpression;
 * use KaririCode\Async\Exception\InvalidCronExpressionException;
 *
 * try {
 *     new CronExpression('0 0 * *');   // four fields
 * } catch (InvalidCronExpressionException $refused) {
 *     assert($refused->expression === '0 0 * *');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-007; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-011.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidCronExpressionException extends ConfigurationException implements InvalidConfigurationException
{
    /** The cron expression, as the code that schedules the task wrote it. */
    public private(set) string $expression = '';

    /** The field of the expression that breaks its rule: minute, hour, day of month, month or day of week. */
    public private(set) string $field = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: AsCode::InvalidCronExpression, message: $message);
    }

    public static function fieldCount(string $expression): self
    {
        $failure = new self('The cron expression ' . self::quote($expression) . ' needs five fields: minute, hour, day of month, month, day of week.');
        $failure->expression = $expression;

        return $failure;
    }

    public static function fieldSyntax(string $expression, string $field): self
    {
        $failure = new self('The ' . $field . ' field of the cron expression ' . self::quote($expression) . ' takes *, numbers of up to nine digits, ranges a-b, steps /n and commas.');
        $failure->expression = $expression;
        $failure->field = $field;

        return $failure;
    }

    public static function fieldRange(string $expression, string $field, int $min, int $max): self
    {
        $failure = new self('The ' . $field . ' field of the cron expression ' . self::quote($expression) . ' allows ' . $min . '–' . $max . ', ranges that go up and steps of 1 or more.');
        $failure->expression = $expression;
        $failure->field = $field;

        return $failure;
    }
}
