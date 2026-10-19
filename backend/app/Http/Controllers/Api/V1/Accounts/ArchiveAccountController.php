<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\ArchiveAccountAction;
use App\Domain\Accounts\Exceptions\MainAccountCannotBeArchived;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;

final readonly class ArchiveAccountController
{
    public function __construct(private ArchiveAccountAction $archiveAccount) {}

    /**
     * @throws MainAccountCannotBeArchived
     */
    public function __invoke(Account $account): AccountResource
    {
        return new AccountResource($this->archiveAccount->handle($account));
    }
}
