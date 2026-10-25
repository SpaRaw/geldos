<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Savings;

use App\Actions\Savings\UpdateSavingsGoalAction;
use App\Domain\Savings\Exceptions\AccountAlreadyLinked;
use App\Http\Requests\Api\V1\Savings\UpdateSavingsGoalRequest;
use App\Http\Resources\Api\V1\Savings\SavingsGoalResource;
use App\Models\SavingsGoal;

final readonly class UpdateSavingsGoalController
{
    public function __construct(private UpdateSavingsGoalAction $updateSavingsGoal) {}

    /**
     * @throws AccountAlreadyLinked
     */
    public function __invoke(UpdateSavingsGoalRequest $request, SavingsGoal $savingsGoal): SavingsGoalResource
    {
        return new SavingsGoalResource(
            $this->updateSavingsGoal->handle($savingsGoal, $request->validated()),
        );
    }
}
