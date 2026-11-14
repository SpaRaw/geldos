<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;

/**
 * Top-up settlement of a shared bank account (GEM-27).
 *
 * - Account change = deposits - withdrawals - expenses paid by the shared account + incomes onto it.
 * - Saldo = deposits - withdrawals + privately paid expenses - privately received incomes
 *   - own expense shares + own income shares - own part of the account change.
 * - Top-up = highest saldo - own saldo, so the member with the highest saldo pays 0.
 *
 * The account change is spread with {@see EqualChangeSplitter}: floor division, the leftover cents go to the
 * members with the lowest user ids. The saldos then add up exactly. If they do not, the inputs are
 * inconsistent (own shares not covering all entries) and `UnbalancedLedger` is thrown.
 */
final readonly class TopUpCalculator
{
    public function __construct(private EqualChangeSplitter $splitter) {}

    /**
     * @param list<MemberBookTotals> $members every member sharing the account change in this book
     * @param int $sharedPaidExpensesCents expenses of the book paid by the shared bank account
     * @param int $sharedIncomesCents incomes of the book received onto the shared bank account
     *
     * @throws InvalidSplit when there is no member or a member repeats
     * @throws UnbalancedLedger when the saldos do not add up to zero
     */
    public function calculate(array $members, int $sharedPaidExpensesCents, int $sharedIncomesCents): TopUpResult
    {
        $accountChange = $sharedIncomesCents - $sharedPaidExpensesCents;

        foreach ($members as $member) {
            $accountChange += $member->depositsCents - $member->withdrawalsCents;
        }

        usort($members, static fn(MemberBookTotals $a, MemberBookTotals $b): int => $a->userId <=> $b->userId);

        $userIds = array_map(static fn(MemberBookTotals $member): int => $member->userId, $members);
        $changeShares = array_values($this->splitter->split($accountChange, $userIds));

        $saldos = array_combine($userIds, array_map(
            static fn(MemberBookTotals $member, int $changeShare): int => $member->depositsCents
                - $member->withdrawalsCents
                + $member->paidExpensesCents
                - $member->receivedIncomesCents
                - $member->ownExpenseSharesCents
                + $member->ownIncomeSharesCents
                - $changeShare,
            $members,
            $changeShares,
        ));

        $sum = array_sum($saldos);

        if ($sum !== 0) {
            throw UnbalancedLedger::withSum($sum);
        }

        // The saldos sum to 0, so the highest is never negative.
        $highest = max(0, ...$saldos);

        return new TopUpResult(
            $saldos,
            array_map(static fn(int $saldo): int => $highest - $saldo, $saldos),
            $accountChange,
        );
    }
}
