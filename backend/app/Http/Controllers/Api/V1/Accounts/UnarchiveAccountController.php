<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\UnarchiveAccountAction;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;

final readonly class UnarchiveAccountController
{
    public function __construct(private UnarchiveAccountAction $unarchiveAccount) {}

    public function __invoke(Account $account): AccountResource
    {
        return new AccountResource($this->unarchiveAccount->handle($account));
    }
}
