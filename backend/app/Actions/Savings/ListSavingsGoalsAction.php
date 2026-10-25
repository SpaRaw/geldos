<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Actions\Accounts\BalanceTotals;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListSavingsGoalsAction
{
    public function __construct(private BalanceTotals $balanceTotals) {}

    /**
     * Goals by end date, then name. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SavingsGoal>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return $user->savingsGoals()
            ->with(['account' => fn(BelongsTo $account) => $this->balanceTotals->addTo($account->getQuery())])
            ->orderBy('ends_on')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
