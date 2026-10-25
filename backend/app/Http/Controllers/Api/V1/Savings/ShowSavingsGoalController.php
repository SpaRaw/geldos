<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Savings;

use App\Actions\Savings\ShowSavingsGoalAction;
use App\Http\Resources\Api\V1\Savings\SavingsGoalResource;
use App\Models\SavingsGoal;

final readonly class ShowSavingsGoalController
{
    public function __construct(private ShowSavingsGoalAction $showSavingsGoal) {}

    public function __invoke(SavingsGoal $savingsGoal): SavingsGoalResource
    {
        return new SavingsGoalResource($this->showSavingsGoal->handle($savingsGoal));
    }
}
