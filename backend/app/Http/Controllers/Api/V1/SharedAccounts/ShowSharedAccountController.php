<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\SharedAccount;

final readonly class ShowSharedAccountController
{
    public function __invoke(SharedAccount $sharedAccount): SharedAccountResource
    {
        return new SharedAccountResource($sharedAccount->loadMissing(['members', 'cards.holder']));
    }
}
