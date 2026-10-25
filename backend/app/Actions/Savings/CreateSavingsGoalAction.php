<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Domain\Shared\Money;
use App\Models\SavingsGoal;
use App\Models\User;

final readonly class CreateSavingsGoalAction
{
    public function handle(
        User $user,
        int $accountId,
        string $name,
        Money $target,
        Money $monthlyRate,
        string $endsOn,
    ): SavingsGoal {
        $goal = $user->savingsGoals()->create([
            'account_id' => $accountId,
            'name' => $name,
            'target_cents' => $target->cents(),
            'monthly_rate_cents' => $monthlyRate->cents(),
            'ends_on' => $endsOn,
        ]);

        return $goal->load('account');
    }
}
