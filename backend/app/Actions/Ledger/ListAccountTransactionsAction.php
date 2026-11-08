<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\Account;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * KON-05: transactions of one account, including transfers that arrive from another account.
 */
final readonly class ListAccountTransactionsAction
{
    public const int PER_PAGE = 50;

    public const string PERIOD_START = '1900-01-01';

    public const string PERIOD_END = '3000-12-31';

    /**
     * @param list<int> $categoryIds no entries means every category
     *
     * @return CursorPaginator<int, Transaction>
     */
    public function handle(
        Account $account,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array $categoryIds = [],
    ): CursorPaginator {
        return Transaction::query()
            ->with(['category', 'sharedTransaction:id,shared_account_id', 'sharedPotMovement:id,shared_pot_id', 'sharedPotMovement.pot:id,shared_account_id'])
            ->where('user_id', $account->user_id)
            ->where(static function (Builder $query) use ($account): void {
                $query->where('account_id', $account->id)->orWhere('counter_account_id', $account->id);
            })
            ->where('booked_on', '>=', $from->toDateString())
            ->where('booked_on', '<', $to->addDay()->toDateString())
            ->when($categoryIds !== [], static fn(Builder $query) => $query->whereIn('category_id', $categoryIds))
            ->orderByDesc('booked_on')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE);
    }
}
