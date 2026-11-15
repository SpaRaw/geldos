<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Accounts\AccountType;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Models\Account;
use App\Models\AccountCardDigit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * TRA-07, KON-09: the card endings of the active private accounts of the current members of a shared account. A card id
 * only resolves inside the group it is asked for.
 */
final readonly class MemberCards
{
    /**
     * @return Collection<int, AccountCardDigit> with `account.user` loaded; ordered by digits
     */
    public function list(int $sharedAccountId): Collection
    {
        return $this->query($sharedAccountId)->with('account.user')->orderBy('digits')->orderBy('id')->get();
    }

    /**
     * Unknown, archived and foreign cards are told apart nowhere, so the answer is no oracle.
     *
     * @throws CardUnavailable
     */
    public function find(int $sharedAccountId, int $cardId): AccountCardDigit
    {
        return $this->query($sharedAccountId)->with('account')->whereKey($cardId)->first() ?? throw CardUnavailable::create();
    }

    /**
     * @return Builder<AccountCardDigit>
     */
    private function query(int $sharedAccountId): Builder
    {
        return AccountCardDigit::query()->whereIn(
            'account_id',
            Account::query()
                ->where('type', AccountType::Private)
                ->whereNull('archived_at')
                ->whereIn('user_id', static fn(QueryBuilder $members): QueryBuilder => $members->select('user_id')->from('shared_account_members')->where('shared_account_id', $sharedAccountId))
                ->select('id'),
        );
    }
}
