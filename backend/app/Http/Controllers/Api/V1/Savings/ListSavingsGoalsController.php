<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Savings;

use App\Actions\Savings\ListSavingsGoalsAction;
use App\Http\Requests\Api\V1\Savings\ListSavingsGoalsRequest;
use App\Http\Resources\Api\V1\Savings\SavingsGoalResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListSavingsGoalsController
{
    public function __construct(private ListSavingsGoalsAction $listSavingsGoals) {}

    public function __invoke(ListSavingsGoalsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $goals = $this->listSavingsGoals->handle(
            user: $user,
            perPage: $request->integer('per_page', ListSavingsGoalsRequest::DEFAULT_PER_PAGE),
        );

        return SavingsGoalResource::collection($goals->withQueryString());
    }
}
