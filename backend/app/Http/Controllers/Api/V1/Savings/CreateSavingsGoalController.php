<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Savings;

use App\Actions\Savings\CreateSavingsGoalAction;
use App\Domain\Savings\Exceptions\AccountAlreadyLinked;
use App\Domain\Shared\Money;
use App\Http\Requests\Api\V1\Savings\CreateSavingsGoalRequest;
use App\Http\Resources\Api\V1\Savings\SavingsGoalResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateSavingsGoalController
{
    public function __construct(private CreateSavingsGoalAction $createSavingsGoal) {}

    /**
     * @throws AccountAlreadyLinked
     */
    public function __invoke(CreateSavingsGoalRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $goal = $this->createSavingsGoal->handle(
            user: $user,
            accountId: $request->integer('account_id'),
            name: $request->string('name')->toString(),
            target: Money::ofCents($request->integer('target_cents')),
            monthlyRate: Money::ofCents($request->integer('monthly_rate_cents')),
            endsOn: $request->string('ends_on')->toString(),
        );

        return new SavingsGoalResource($goal)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
