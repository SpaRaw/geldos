<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\UpdatePotMovementAction;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Http\Requests\Api\V1\SharedAccounts\UpdatePotMovementRequest;
use App\Http\Resources\Api\V1\SharedAccounts\PotMovementResource;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class UpdatePotMovementController
{
    public function __construct(private UpdatePotMovementAction $updatePotMovement) {}

    /**
     * @throws PotNotActive
     */
    public function __invoke(UpdatePotMovementRequest $request, SharedAccount $sharedAccount, SharedPotMovement $movement, #[CurrentUser] User $user): PotMovementResource
    {
        return new PotMovementResource($this->updatePotMovement->handle($user, $sharedAccount, $movement, $request->validated()));
    }
}
