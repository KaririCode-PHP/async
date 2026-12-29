<?php

declare(strict_types=1);

namespace KaririCode\Async\Tests\Unit\Core\Scheduler;

use KaririCode\Async\Core\Scheduler\CronExpression;
use KaririCode\Async\Exception\InvalidCronExpressionException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CronExpression::class)]
#[CoversClass(InvalidCronExpressionException::class)]
final class CronExpressionTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function moments(): iterable
    {
        // 2026-11-27 is a Friday (weekday 5); 2026-11-29 a Sunday
        yield 'every minute' => ['* * * * *', '2026-11-27 13:37', true];
        yield 'an exact minute' => ['15 * * * *', '2026-11-27 13:15', true];
        yield 'another minute' => ['15 * * * *', '2026-11-27 13:16', false];
        yield 'a list' => ['1,5,10 * * * *', '2026-11-27 13:05', true];
        yield 'not in the list' => ['1,5,10 * * * *', '2026-11-27 13:06', false];
        yield 'a range, lower end' => ['5-10 * * * *', '2026-11-27 13:05', true];
        yield 'a range, upper end' => ['5-10 * * * *', '2026-11-27 13:10', true];
        yield 'past the range' => ['5-10 * * * *', '2026-11-27 13:11', false];
        yield 'a step from *' => ['*/15 * * * *', '2026-11-27 13:45', true];
        yield 'off the step from *' => ['*/15 * * * *', '2026-11-27 13:40', false];
        yield 'a step within a range' => ['1-10/3 * * * *', '2026-11-27 13:10', true];
        yield 'off the step within a range' => ['1-10/3 * * * *', '2026-11-27 13:02', false];
        yield 'a/n runs to the end' => ['50/5 * * * *', '2026-11-27 13:55', true];
        yield 'a/n starts at a' => ['50/5 * * * *', '2026-11-27 13:45', false];
        yield 'a step wider than the field' => ['*/100 * * * *', '2026-11-27 13:00', true];
        yield 'an hour' => ['0 9 * * *', '2026-11-27 09:00', true];
        yield 'a month' => ['0 9 * 12 *', '2026-11-27 09:00', false];
        yield 'weekdays' => ['0 9 * * 1-5', '2026-11-27 09:00', true];
        yield 'weekend' => ['0 9 * * 6,0', '2026-11-27 09:00', false];
        yield '7 is Sunday' => ['0 9 * * 7', '2026-11-29 09:00', true];
        yield '0 is Sunday' => ['0 9 * * 0', '2026-11-29 09:00', true];
        yield 'day of month alone' => ['0 9 27 * *', '2026-11-27 09:00', true];
        yield 'day of month, other day' => ['0 9 1 * *', '2026-11-27 09:00', false];
        yield 'both day fields: either matches (week day)' => ['0 9 1 * 5', '2026-11-27 09:00', true];
        yield 'both day fields: either matches (month day)' => ['0 9 27 * 1', '2026-11-27 09:00', true];
        yield 'both day fields: neither matches' => ['0 9 1 * 1', '2026-11-27 09:00', false];
        yield 'leading zeros' => ['05 09 * * *', '2026-11-27 09:05', true];
        yield 'extra spaces' => ['  0   9 * *  * ', '2026-11-27 09:00', true];
        yield 'a number filled up with zeros' => ['0000000005 0-0000000009 * * *', '2026-11-27 09:05', true];
        yield 'hundreds of zeros' => [str_repeat('0', 400) . '5 * * * *', '2026-11-27 09:05', true];
        yield 'a step filled up with zeros' => ['*/0000000005 * * * *', '2026-11-27 09:55', true];
        yield 'a step of ten digits runs at the first value' => ['*/9999999999 * * * *', '2026-11-27 09:00', true];
        yield 'a step of ten digits runs at no other value' => ['*/9999999999 * * * *', '2026-11-27 09:59', false];
        yield 'a step of more digits than a float holds' => ['7/' . str_repeat('9', 400) . ' * * * *', '2026-11-27 09:07', true];
    }

    #[DataProvider('moments')]
    #[Test]
    public function anExpressionMatchesTheMomentsItsFieldsAllow(string $expression, string $moment, bool $expected): void
    {
        $cron = new CronExpression($expression);

        self::assertSame($expected, $cron->matches(new \DateTimeImmutable($moment, new \DateTimeZone('UTC'))));
        self::assertSame($expression, $cron->expression);
    }

    #[Test]
    public function aMomentIsReadInItsOwnTimeZone(): void
    {
        $cron = new CronExpression('0 9 * * *');

        self::assertTrue($cron->matches(new \DateTimeImmutable('2026-11-27 09:00', new \DateTimeZone('America/Fortaleza'))));
        self::assertFalse($cron->matches(new \DateTimeImmutable('2026-11-27 09:00', new \DateTimeZone('America/Fortaleza'))->setTimezone(new \DateTimeZone('UTC'))));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidExpressions(): iterable
    {
        yield 'one word' => ['invalid', '', 'needs five fields'];
        yield 'three fields' => ['* * *', '', 'needs five fields'];
        yield 'six fields' => ['* * * * * *', '', 'needs five fields'];
        yield 'empty' => ['', '', 'needs five fields'];
        yield 'a minute of 60' => ['60 * * * *', 'minute', 'allows 0–59'];
        yield 'an hour of 24' => ['0 24 * * *', 'hour', 'allows 0–23'];
        yield 'a day of month of 0' => ['0 0 0 * *', 'day of month', 'allows 1–31'];
        yield 'a month of 13' => ['0 0 * 13 *', 'month', 'allows 1–12'];
        yield 'a day of week of 8' => ['0 0 * * 8', 'day of week', 'allows 0–7'];
        yield 'a range that goes down' => ['10-5 * * * *', 'minute', 'ranges that go up'];
        yield 'a step of 0' => ['*/0 * * * *', 'minute', 'steps of 1 or more'];
        yield 'a name' => ['0 0 * * MON', 'day of week', 'takes *, numbers'];
        yield 'an empty list element' => ['1,,2 * * * *', 'minute', 'takes *, numbers'];
        yield 'a negative number' => ['-1 * * * *', 'minute', 'takes *, numbers'];
        yield 'a step of a step' => ['*/5/2 * * * *', 'minute', 'takes *, numbers'];
        yield 'a question mark' => ['0 0 ? * *', 'day of month', 'takes *, numbers'];
        yield 'ten digits' => ['1000000005 * * * *', 'minute', 'allows 0–59'];
        yield 'more digits than a float holds' => [str_repeat('9', 400) . ' * * * *', 'minute', 'allows 0–59'];
        yield 'a range that ends in more digits than a float holds' => ['0 0-' . str_repeat('9', 400) . ' * * *', 'hour', 'allows 0–23'];
        yield 'a step of hundreds of zeros' => ['0 0 */' . str_repeat('0', 400) . ' * *', 'day of month', 'steps of 1 or more'];
    }

    #[DataProvider('invalidExpressions')]
    #[Group('fail-closed')]
    #[Test]
    public function anInvalidExpressionIsRefusedWithTheFieldNamed(string $expression, string $field, string $rule): void
    {
        try {
            new CronExpression($expression);
            self::fail('refused');
        } catch (InvalidCronExpressionException $e) {
            self::assertSame(3040, $e->getCode());
            self::assertSame([$expression, $field], [$e->expression, $e->field]);
            self::assertStringContainsString($rule, $e->getMessage());
            self::assertStringStartsWith($field === '' ? '[AS_3040] The cron expression ' : "[AS_3040] The {$field} field of the cron expression ", $e->getMessage());
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRefusedExpressionCannotBreakTheLogLine(): void
    {
        foreach (["61 * * * *\r\nInjected: 1", "\e[2J* * * * *", "* * * * MON\0"] as $hostile) {
            try {
                new CronExpression($hostile);
                self::fail('refused');
            } catch (InvalidCronExpressionException $e) {
                self::assertDoesNotMatchRegularExpression('/[[:cntrl:]]/', $e->getMessage());
            }
        }
    }

    #[Test]
    public function sevenIsSundayWhateverTheOtherFields(): void
    {
        $januarySundays = new CronExpression('0 0 * 1 7'); // July (7) is not among the months
        $utc = new \DateTimeZone('UTC');

        self::assertTrue($januarySundays->matches(new \DateTimeImmutable('2026-01-04 00:00', $utc)), 'a Sunday in January');
        self::assertFalse($januarySundays->matches(new \DateTimeImmutable('2026-01-05 00:00', $utc)), 'a Monday');
        self::assertFalse($januarySundays->matches(new \DateTimeImmutable('2026-07-05 00:00', $utc)), 'a Sunday in July');
    }
}
