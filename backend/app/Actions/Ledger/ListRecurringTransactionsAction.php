<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\RecurringTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class ListRecurringTransactionsAction
{
    /**
     * Rules by start date, newest first. Shared rules of accounts the user left are hidden. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, RecurringTransaction>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return $user->recurringTransactions()
            ->where(static function (Builder $query) use ($user): void {
                $query->whereNull('shared_account_id')
                    ->orWhereIn('shared_account_id', DB::table('shared_account_members')->where('user_id', $user->id)->select('shared_account_id'));
            })
            ->with('category')
            ->orderByDesc('start_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
