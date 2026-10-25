<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Savings;

use App\Actions\Savings\DeleteSavingsGoalAction;
use App\Models\SavingsGoal;
use Illuminate\Http\Response;

final readonly class DeleteSavingsGoalController
{
    public function __construct(private DeleteSavingsGoalAction $deleteSavingsGoal) {}

    public function __invoke(SavingsGoal $savingsGoal): Response
    {
        $this->deleteSavingsGoal->handle($savingsGoal);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
