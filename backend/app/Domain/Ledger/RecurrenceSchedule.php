<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use DateTimeImmutable;

/**
 * Due dates of a recurring transaction (TRA-05).
 *
 * Every occurrence is derived from the start date (not from the previous occurrence), so a
 * month-end clamp never drifts: a rule starting on Jan 31 books Feb 28, then Mar 31 again.
 * A day missing in the target month (31st in April, Feb 29 in a common year) clamps to the month's last day.
 */
final readonly class RecurrenceSchedule
{
    private const string DAY = 'Y-m-d';

    public function __construct(
        private RecurrenceInterval $interval,
        private DateTimeImmutable $startOn,
    ) {}

    /**
     * Compares calendar dates only: time of day and time zone of the arguments are ignored.
     * The caller passes the earlier of "today" and the rule's end date as $limit.
     *
     * @return list<DateTimeImmutable> dates at midnight, ascending, inclusive of $limit
     */
    public function dueUntil(DateTimeImmutable $limit): array
    {
        $last = $limit->format(self::DAY);
        $due = [];

        for ($index = 0; ; ++$index) {
            $occurrence = $this->occurrence($index);

            if ($occurrence->format(self::DAY) > $last) {
                return $due;
            }

            $due[] = $occurrence;
        }
    }

    /**
     * First occurrence on or after $from (calendar dates only). The caller compares it with the rule's end date.
     */
    public function nextOnOrAfter(DateTimeImmutable $from): DateTimeImmutable
    {
        $first = $from->format(self::DAY);

        for ($index = 0; ; ++$index) {
            $occurrence = $this->occurrence($index);

            if ($occurrence->format(self::DAY) >= $first) {
                return $occurrence;
            }
        }
    }

    private function occurrence(int $index): DateTimeImmutable
    {
        $start = $this->startOn->setTime(0, 0);
        $months = $this->interval === RecurrenceInterval::Monthly ? $index : $index * 12;

        $firstOfMonth = $start->modify('first day of this month')->modify(sprintf('+%d months', $months));
        $day = min((int) $start->format('j'), (int) $firstOfMonth->format('t'));

        return $firstOfMonth->setDate((int) $firstOfMonth->format('Y'), (int) $firstOfMonth->format('n'), $day);
    }
}
