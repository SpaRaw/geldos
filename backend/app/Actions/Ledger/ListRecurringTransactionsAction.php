<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\RecurringTransaction;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListRecurringTransactionsAction
{
    /**
     * Rules by start date, newest first. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, RecurringTransaction>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return $user->recurringTransactions()
            ->with('category')
            ->orderByDesc('start_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
