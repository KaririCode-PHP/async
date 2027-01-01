<?php

declare(strict_types=1);

namespace KaririCode\Async\Core\Scheduler;

use KaririCode\Async\Exception\InvalidCronExpressionException;

/**
 * A five-field cron expression — minute, hour, day of month, month, day of
 * week — parsed once and checked against a moment. Each field takes `*`,
 * a number, a range `a-b`, a step `*\/n`, `a-b/n` or `a/n` (from a to the
 * end), and lists of those separated by commas. Day of week runs 0–6 from
 * Sunday, and 7 is Sunday too. As in Vixie cron, when both day of month and
 * day of week are restricted, a day matches if either one does.
 *
 * Preconditions: every field is valid; anything else — a sixth field, a
 * name such as MON, a value out of range, a range that goes down, a step
 * of 0 — throws InvalidConfigurationException (3040) with the field named.
 * A date that never comes, such as 30 February, is accepted.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Async\Core\Scheduler\CronExpression;
 *
 * $weekdayMornings = new CronExpression('30 7 * * 1-5');
 * $utc = new DateTimeZone('UTC');
 *
 * assert($weekdayMornings->matches(new DateTimeImmutable('2026-11-27 07:30', $utc)));    // Friday
 * assert(!$weekdayMornings->matches(new DateTimeImmutable('2026-11-28 07:30', $utc)));   // Saturday
 * ```
 *
 * References: ADR-007 (Cron Expressions); ADR-005; crontab(5).
 *
 * @see https://man7.org/linux/man-pages/man5/crontab.5.html
 *
 * @since 4.2.0
 *
 * @api
 */
final readonly class CronExpression
{
    private const array FIELDS = [
        ['minute', 0, 59],
        ['hour', 0, 23],
        ['day of month', 1, 31],
        ['month', 1, 12],
        ['day of week', 0, 7],
    ];

    /** @var list<array<int, true>> The values each field allows */
    private array $allowed;

    /** Whether the minute or the hour has a `*`, so the task comes again every so often, and not at a fixed time (cron(8)). */
    public bool $repeats;

    private bool $dayOfMonthRestricted;

    private bool $dayOfWeekRestricted;

    public function __construct(public string $expression)
    {
        $parts = preg_split('/\s+/', $expression, -1, \PREG_SPLIT_NO_EMPTY); // no empty field from spaces at either end

        if (!\is_array($parts) || \count($parts) !== 5) {
            throw InvalidCronExpressionException::fieldCount($expression);
        }

        $allowed = [];

        foreach (self::FIELDS as $index => [$name, $min, $max]) {
            $allowed[] = $this->field(field: $parts[$index], name: $name, min: $min, max: $max);
        }

        // 7 and 0 are both Sunday
        if (isset($allowed[4][7])) {
            $allowed[4][0] = true;
        }

        $this->allowed = $allowed;
        $this->dayOfMonthRestricted = $parts[2] !== '*';
        $this->dayOfWeekRestricted = $parts[4] !== '*';
        $this->repeats = str_contains($parts[0] . $parts[1], '*');
    }

    /** Whether the expression fires in the minute of $moment, read in $moment's own time zone. */
    public function matches(\DateTimeInterface $moment): bool
    {
        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = array_map('intval', explode(' ', $moment->format('i G j n w')));

        return ($this->allowed[0][$minute] ?? false)
            && ($this->allowed[1][$hour] ?? false)
            && ($this->allowed[3][$month] ?? false)
            && $this->dayMatches($dayOfMonth, $dayOfWeek);
    }

    private function dayMatches(int $dayOfMonth, int $dayOfWeek): bool
    {
        $byMonthDay = $this->allowed[2][$dayOfMonth] ?? false;
        $byWeekDay = $this->allowed[4][$dayOfWeek] ?? false;

        // Vixie cron: two restricted day fields are alternatives
        if ($this->dayOfMonthRestricted && $this->dayOfWeekRestricted) {
            return $byMonthDay || $byWeekDay;
        }

        return $byMonthDay && $byWeekDay;
    }

    /** @return array<int, true> */
    private function field(string $field, string $name, int $min, int $max): array
    {
        $allowed = [];

        foreach (explode(',', $field) as $segment) {
            $allowed += $this->segment(segment: $segment, name: $name, min: $min, max: $max);
        }

        return $allowed;
    }

    /**
     * One list element: `*`, `a`, `a-b`, each with an optional `/step`.
     *
     * @return array<int, true>
     */
    private function segment(string $segment, string $name, int $min, int $max): array
    {
        if (preg_match('/\A(?:(\*)|(\d+)(?:-(\d+))?)(?:\/(\d+))?\z/', $segment, $match, \PREG_UNMATCHED_AS_NULL) !== 1) {
            throw InvalidCronExpressionException::fieldSyntax(expression: $this->expression, field: $name);
        }

        [, $star, $first, $last, $every] = $match;
        $step = $every === null ? 1 : self::number($every);
        $from = $first === null ? $min : self::number($first); // no number: *
        $to = match (true) {
            $star !== null => $max,
            $last !== null => self::number($last),
            $every !== null => $max, // a/n runs from a to the end
            default => $from,
        };

        if ($from < $min || $to > $max || $from > $to || $step < 1) {
            throw InvalidCronExpressionException::fieldRange(expression: $this->expression, field: $name, min: $min, max: $max);
        }

        $values = [];

        for ($value = $from; $value <= $to; $value += $step) {
            $values[$value] = true; // a loop, not range(): PHP 8.3 refuses a step wider than the range
        }

        return $values;
    }

    /**
     * Digits the pattern matched. The first nine after the leading zeros are enough: they fit an int on every platform,
     * and a longer number stays far above every field. A cast of all digits reads one too large for a float as 0.
     */
    private static function number(string $digits): int
    {
        return (int) substr(ltrim($digits, '0'), 0, 9);
    }
}
