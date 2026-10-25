<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Models\SavingsGoal;

final readonly class ShowSavingsGoalAction
{
    public function handle(SavingsGoal $goal): SavingsGoal
    {
        return $goal->loadMissing('account');
    }
}
