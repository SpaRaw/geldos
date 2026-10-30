<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ledger;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\RecurrenceSchedule;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecurrenceSchedule::class)]
final class RecurrenceScheduleTest extends TestCase
{
    /**
     * @return iterable<string, array{RecurrenceInterval, string, string, list<string>}>
     */
    public static function schedules(): iterable
    {
        yield 'monthly on the 15th' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-04-20', ['2026-01-15', '2026-02-15', '2026-03-15', '2026-04-15']];

        yield 'monthly 31st clamps to month end, returns to 31st' => [RecurrenceInterval::Monthly, '2026-01-31', '2026-05-31', ['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31']];

        yield 'monthly 31st clamps to Feb 29 in a leap year' => [RecurrenceInterval::Monthly, '2028-01-31', '2028-03-01', ['2028-01-31', '2028-02-29']];

        yield 'monthly 30th clamps to Feb 28' => [RecurrenceInterval::Monthly, '2026-01-30', '2026-02-28', ['2026-01-30', '2026-02-28']];

        yield 'monthly crosses the year' => [RecurrenceInterval::Monthly, '2025-11-10', '2026-01-10', ['2025-11-10', '2025-12-10', '2026-01-10']];

        yield 'yearly' => [RecurrenceInterval::Yearly, '2024-03-10', '2026-03-10', ['2024-03-10', '2025-03-10', '2026-03-10']];

        yield 'yearly Feb 29 falls back to Feb 28 and returns to Feb 29' => [RecurrenceInterval::Yearly, '2024-02-29', '2028-02-29', ['2024-02-29', '2025-02-28', '2026-02-28', '2027-02-28', '2028-02-29']];

        yield 'start in the future yields nothing' => [RecurrenceInterval::Monthly, '2026-06-01', '2026-05-31', []];

        yield 'start today is due' => [RecurrenceInterval::Monthly, '2026-06-01', '2026-06-01', ['2026-06-01']];

        yield 'limit is inclusive' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-03-15', ['2026-01-15', '2026-02-15', '2026-03-15']];

        yield 'limit one day before the next occurrence stops' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-03-14', ['2026-01-15', '2026-02-15']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('schedules')]
    public function test_due_dates_up_to_the_limit(RecurrenceInterval $interval, string $start, string $limit, array $expected): void
    {
        $schedule = new RecurrenceSchedule($interval, new DateTimeImmutable($start . ' 13:45:00'));

        $due = array_map(
            static fn(DateTimeImmutable $date): string => $date->format('Y-m-d'),
            $schedule->dueUntil(new DateTimeImmutable($limit . ' 01:00:00')),
        );

        self::assertSame($expected, $due);
    }

    /**
     * @return iterable<string, array{RecurrenceInterval, string, string, string}>
     */
    public static function nextDates(): iterable
    {
        yield 'monthly later this month' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-03-10', '2026-03-15'];

        yield 'monthly today counts' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-03-15', '2026-03-15'];

        yield 'monthly after this month s day rolls over' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-03-16', '2026-04-15'];

        yield 'monthly 31st clamps' => [RecurrenceInterval::Monthly, '2026-01-31', '2026-02-01', '2026-02-28'];

        yield 'yearly next year' => [RecurrenceInterval::Yearly, '2024-03-10', '2026-03-11', '2027-03-10'];

        yield 'start in the future is the first date' => [RecurrenceInterval::Monthly, '2026-06-01', '2026-05-01', '2026-06-01'];
    }

    #[DataProvider('nextDates')]
    public function test_next_booking_date_on_or_after_a_day(RecurrenceInterval $interval, string $start, string $from, string $expected): void
    {
        $schedule = new RecurrenceSchedule($interval, new DateTimeImmutable($start . ' 13:45:00'));

        $next = $schedule->nextOnOrAfter(new DateTimeImmutable($from . ' 01:00:00'));

        self::assertSame($expected, $next->format('Y-m-d'));
    }
}
