<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Models\SavingsGoal;

final readonly class DeleteSavingsGoalAction
{
    public function handle(SavingsGoal $goal): void
    {
        $goal->delete();
    }
}
