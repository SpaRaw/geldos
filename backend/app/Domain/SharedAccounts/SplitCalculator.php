<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;

/**
 * Splits an amount of cents across participants. The shares always add up to the total.
 *
 * Rounding rule, identical in every mode: shares are rounded down to whole cents, then the cents left over
 * are handed out one each, so the result is deterministic and independent of the participants' input order.
 *
 * - Equal: everyone gets `intdiv(total, n)`. The remainder goes to the participants with the lowest user ids.
 * - Absolute: values are the shares. They must sum to the total.
 * - Percent: values are basis points (100 % = 10000) and must sum to 10000. Share = floor(total * bp / 10000).
 *   Leftover cents go to the largest fractional remainders first, ties to the lowest user id.
 *
 * Integer-only arithmetic that cannot overflow: sums are checked before they are formed and
 * `total * bp` is evaluated as `intdiv(total, 10000) * bp + (total % 10000) * bp / 10000`.
 */
final readonly class SplitCalculator
{
    private const int BASIS_POINTS_TOTAL = 10_000;

    /**
     * @param list<SplitParticipant> $participants
     *
     * @throws InvalidSplit when the total is not positive, there is no participant, a participant repeats,
     *                      or an absolute/percent value is not positive
     * @throws SplitSumMismatch when absolute values do not sum to the total or percent values to 10000
     *
     * @return array<int, int> cents keyed by user id, ascending user id
     */
    public function calculate(int $totalCents, SplitMode $mode, array $participants): array
    {
        if ($totalCents <= 0) {
            throw InvalidSplit::nonPositiveTotal($totalCents);
        }

        $byUserId = $this->indexByUserId($mode, $participants);

        return match ($mode) {
            SplitMode::Equal => $this->splitEqually($totalCents, array_keys($byUserId)),
            SplitMode::Absolute => $this->splitAbsolute($totalCents, $byUserId),
            SplitMode::Percent => $this->splitByPercent($totalCents, $byUserId),
        };
    }

    /**
     * @param list<SplitParticipant> $participants
     *
     * @throws InvalidSplit
     *
     * @return array<int, SplitParticipant> ascending user id
     */
    private function indexByUserId(SplitMode $mode, array $participants): array
    {
        if ($participants === []) {
            throw InvalidSplit::noParticipants();
        }

        $byUserId = [];

        foreach ($participants as $participant) {
            if (array_key_exists($participant->userId, $byUserId)) {
                throw InvalidSplit::duplicateParticipant($participant->userId);
            }

            if ($mode !== SplitMode::Equal && $participant->value <= 0) {
                throw InvalidSplit::nonPositiveValue($participant->userId, $participant->value);
            }

            $byUserId[$participant->userId] = $participant;
        }

        ksort($byUserId);

        return $byUserId;
    }

    /**
     * @param list<int> $userIds ascending
     *
     * @return array<int, int>
     */
    private function splitEqually(int $totalCents, array $userIds): array
    {
        $base = intdiv($totalCents, count($userIds));
        $remainder = $totalCents % count($userIds);

        $shares = [];

        foreach ($userIds as $position => $userId) {
            $shares[$userId] = $position < $remainder ? $base + 1 : $base;
        }

        return $shares;
    }

    /**
     * @param array<int, SplitParticipant> $byUserId
     *
     * @throws SplitSumMismatch
     *
     * @return array<int, int>
     */
    private function splitAbsolute(int $totalCents, array $byUserId): array
    {
        $shares = array_map(static fn(SplitParticipant $participant): int => $participant->value, $byUserId);

        $this->assertSumsTo($totalCents, SplitMode::Absolute, $shares);

        return $shares;
    }

    /**
     * @param array<int, SplitParticipant> $byUserId
     *
     * @throws SplitSumMismatch
     *
     * @return array<int, int>
     */
    private function splitByPercent(int $totalCents, array $byUserId): array
    {
        $basisPoints = array_map(static fn(SplitParticipant $participant): int => $participant->value, $byUserId);

        $this->assertSumsTo(self::BASIS_POINTS_TOTAL, SplitMode::Percent, $basisPoints);

        $wholeUnits = intdiv($totalCents, self::BASIS_POINTS_TOTAL);
        $restCents = $totalCents % self::BASIS_POINTS_TOTAL;

        $rows = [];

        foreach ($basisPoints as $userId => $bp) {
            $rows[] = [
                'userId' => $userId,
                'floorCents' => $wholeUnits * $bp + intdiv($restCents * $bp, self::BASIS_POINTS_TOTAL),
                'remainder' => $restCents * $bp % self::BASIS_POINTS_TOTAL,
            ];
        }

        $leftoverCents = $totalCents - array_sum(array_column($rows, 'floorCents'));

        usort(
            $rows,
            static fn(array $a, array $b): int => [$b['remainder'], $a['userId']] <=> [$a['remainder'], $b['userId']],
        );

        $shares = [];

        foreach ($rows as $rank => $row) {
            $shares[$row['userId']] = $row['floorCents'] + ($rank < $leftoverCents ? 1 : 0);
        }

        ksort($shares);

        return $shares;
    }

    /**
     * Compares before adding, so the running sum never exceeds `$expected` and cannot overflow.
     *
     * @param array<int, int> $positiveValues
     *
     * @throws SplitSumMismatch
     */
    private function assertSumsTo(int $expected, SplitMode $mode, array $positiveValues): void
    {
        $sum = 0;

        foreach ($positiveValues as $value) {
            if ($value > $expected - $sum) {
                throw SplitSumMismatch::for($mode, $expected);
            }

            $sum += $value;
        }

        if ($sum !== $expected) {
            throw SplitSumMismatch::for($mode, $expected);
        }
    }
}
