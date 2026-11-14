<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;

/**
 * Spreads a signed amount of cents evenly over members. The shares always add up to the amount.
 *
 * Rounding rule: every member gets `floor(amount / n)`, so the leftover is never negative. The leftover cents
 * go one each to the members with the lowest user ids. Deterministic and independent of the input order.
 */
final readonly class EqualChangeSplitter
{
    /**
     * @param list<int> $userIds
     *
     * @throws InvalidSplit when there is no member or a member repeats
     *
     * @return array<int, int> cents keyed by user id, ascending user id
     */
    public function split(int $amountCents, array $userIds): array
    {
        if ($userIds === []) {
            throw InvalidSplit::noParticipants();
        }

        $seen = [];

        foreach ($userIds as $userId) {
            if (array_key_exists($userId, $seen)) {
                throw InvalidSplit::duplicateParticipant($userId);
            }

            $seen[$userId] = true;
        }

        sort($userIds);

        $count = count($userIds);
        $base = intdiv($amountCents, $count) - ($amountCents % $count < 0 ? 1 : 0);
        $leftover = $amountCents - $base * $count;

        $shares = [];

        foreach ($userIds as $position => $userId) {
            $shares[$userId] = $position < $leftover ? $base + 1 : $base;
        }

        return $shares;
    }
}
