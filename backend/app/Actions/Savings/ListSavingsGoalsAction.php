<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListSavingsGoalsAction
{
    /**
     * Goals by end date, then name. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SavingsGoal>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return $user->savingsGoals()
            ->with('account')
            ->orderBy('ends_on')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
