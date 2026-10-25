<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Models\SavingsGoal;

final readonly class UpdateSavingsGoalAction
{
    /**
     * @param array<string, mixed> $changes validated attributes only
     */
    public function handle(SavingsGoal $goal, array $changes): SavingsGoal
    {
        $goal->update($changes);

        return $goal->load('account');
    }
}
