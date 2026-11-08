<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreatePotMovementAction;
use App\Actions\SharedAccounts\TargetAccountResolver;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Http\Requests\Api\V1\SharedAccounts\CreatePotMovementRequest;
use App\Http\Resources\Api\V1\SharedAccounts\PotMovementResource;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreatePotMovementController
{
    public function __construct(
        private CreatePotMovementAction $createPotMovement,
        private TargetAccountResolver $targetAccount,
    ) {}

    /**
     * @throws PotNotActive
     */
    public function __invoke(CreatePotMovementRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): JsonResponse
    {
        $movement = $this->createPotMovement->handle(
            $user,
            $sharedAccount,
            PotMovementKind::from($request->string('kind')->toString()),
            Money::ofCents($request->integer('amount_cents')),
            CarbonImmutable::parse($request->string('booked_on')->toString()),
            $request->string('description')->toString(),
            $request->has('account_id')
                ? $user->accounts()->findOrFail($request->integer('account_id'))
                : $this->targetAccount->handle($user, $sharedAccount),
        );

        return new PotMovementResource($movement)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
