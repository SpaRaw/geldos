<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\RenameAccountAction;
use App\Http\Requests\Api\V1\Accounts\RenameAccountRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;

final readonly class RenameAccountController
{
    public function __construct(private RenameAccountAction $renameAccount) {}

    public function __invoke(RenameAccountRequest $request, Account $account): AccountResource
    {
        return new AccountResource(
            $this->renameAccount->handle($account, $request->string('name')->toString()),
        );
    }
}
