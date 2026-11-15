<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ReplaceSharedAccountCardsAction;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Http\Requests\Api\V1\SharedAccounts\ReplaceSharedAccountCardsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\SharedAccount;

final readonly class ReplaceSharedAccountCardsController
{
    public function __construct(private ReplaceSharedAccountCardsAction $replaceCards) {}

    /**
     * @throws PotNotActive
     */
    public function __invoke(ReplaceSharedAccountCardsRequest $request, SharedAccount $sharedAccount): SharedAccountResource
    {
        return new SharedAccountResource($this->replaceCards->handle($sharedAccount, $request->cards()));
    }
}
