<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ActivateSharedPotAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\PotAlreadyActive;
use App\Http\Requests\Api\V1\SharedAccounts\ActivateSharedPotRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedPotResource;
use App\Models\SharedAccount;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ActivateSharedPotController
{
    public function __construct(private ActivateSharedPotAction $activateSharedPot) {}

    /**
     * @throws MoneyOverflow
     * @throws PotAlreadyActive
     */
    public function __invoke(ActivateSharedPotRequest $request, SharedAccount $sharedAccount): JsonResponse
    {
        $summary = $this->activateSharedPot->handle($sharedAccount, $request->startBalance());

        return new SharedPotResource($summary)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
