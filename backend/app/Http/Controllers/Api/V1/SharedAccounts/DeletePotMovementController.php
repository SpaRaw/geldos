<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeletePotMovementAction;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use Illuminate\Http\Response;

final readonly class DeletePotMovementController
{
    public function __construct(private DeletePotMovementAction $deletePotMovement) {}

    /**
     * @throws PotNotActive
     */
    public function __invoke(SharedAccount $sharedAccount, SharedPotMovement $movement): Response
    {
        $this->deletePotMovement->handle($sharedAccount, $movement);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
