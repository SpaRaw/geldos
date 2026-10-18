<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;

/**
 * Turns the net balances of a shared account into few payments between its members (GEM-06).
 *
 * Input: user id => net balance in cents. Positive means the member is owed money,
 * negative means the member owes money. The balances must add up to zero.
 *
 * Algorithm (greedy): as long as someone owes money, the member who owes the most pays
 * the member who is owed the most. The transfer is the smaller of the two amounts, so at least
 * one of them is settled afterwards. The remainder stays in the pool and the next round
 * picks the largest again.
 *
 * Tie rule: when several members owe (or are owed) the same largest amount, the lowest user id
 * goes first. Input order is irrelevant, so the result is deterministic.
 *
 * Every round settles at least one member and the last round settles two, so n members with a
 * non-zero balance need at most n - 1 transfers. Members with a zero balance take no part.
 * Finding the true minimum is NP-hard, so this is a heuristic. Groups are small.
 */
final readonly class SettlementMinimizer
{
    /**
     * @param array<int, int> $netBalances
     *
     * @throws UnbalancedLedger
     *
     * @return list<SettlementTransfer>
     */
    public function minimize(array $netBalances): array
    {
        $sum = array_sum($netBalances);

        if ($sum !== 0) {
            throw UnbalancedLedger::withSum($sum);
        }

        $debts = [];
        $credits = [];

        foreach ($netBalances as $userId => $cents) {
            if ($cents < 0) {
                $debts[$userId] = -$cents;
            } elseif ($cents > 0) {
                $credits[$userId] = $cents;
            }
        }

        $transfers = [];

        while ($debts !== [] && $credits !== []) {
            [$debtorId, $debt] = $this->largest($debts);
            [$creditorId, $credit] = $this->largest($credits);
            $cents = min($debt, $credit);

            $transfers[] = new SettlementTransfer($debtorId, $creditorId, $cents);

            $debts = $this->withRemaining($debts, $debtorId, $debt - $cents);
            $credits = $this->withRemaining($credits, $creditorId, $credit - $cents);
        }

        return $transfers;
    }

    /**
     * @param non-empty-array<int, int> $amounts
     *
     * @return array{int, int} user id and amount of the largest entry, lowest user id on a tie
     */
    private function largest(array $amounts): array
    {
        $leaderId = array_key_first($amounts);
        $leaderCents = reset($amounts);

        foreach ($amounts as $userId => $cents) {
            if ($cents > $leaderCents || ($cents === $leaderCents && $userId < $leaderId)) {
                $leaderId = $userId;
                $leaderCents = $cents;
            }
        }

        return [$leaderId, $leaderCents];
    }

    /**
     * @param array<int, int> $amounts
     *
     * @return array<int, int>
     */
    private function withRemaining(array $amounts, int $userId, int $remainingCents): array
    {
        if ($remainingCents === 0) {
            unset($amounts[$userId]);
        } else {
            $amounts[$userId] = $remainingCents;
        }

        return $amounts;
    }
}
