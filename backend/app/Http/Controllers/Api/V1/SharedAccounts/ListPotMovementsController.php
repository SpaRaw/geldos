<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListPotMovementsAction;
use App\Http\Requests\Api\V1\SharedAccounts\ListPotMovementsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\PotMovementResource;
use App\Models\SharedAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListPotMovementsController
{
    public function __construct(private ListPotMovementsAction $listMovements) {}

    public function __invoke(ListPotMovementsRequest $request, SharedAccount $sharedAccount): AnonymousResourceCollection
    {
        return PotMovementResource::collection($this->listMovements->handle(
            $sharedAccount,
            $request->string('from')->toString(),
            $request->string('to')->toString(),
            $request->integer('per_page', ListPotMovementsRequest::DEFAULT_PER_PAGE),
        )->withQueryString());
    }
}
