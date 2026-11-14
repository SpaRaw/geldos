<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\UpdateSharedAccountAction;
use App\Domain\SharedAccounts\Exceptions\BankAccountRulesRunning;
use App\Http\Requests\Api\V1\SharedAccounts\UpdateSharedAccountRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\SharedAccount;

final readonly class UpdateSharedAccountController
{
    public function __construct(private UpdateSharedAccountAction $updateSharedAccount) {}

    /**
     * @throws BankAccountRulesRunning
     */
    public function __invoke(UpdateSharedAccountRequest $request, SharedAccount $sharedAccount): SharedAccountResource
    {
        return new SharedAccountResource(
            $this->updateSharedAccount->handle($sharedAccount, $request->validated()),
        );
    }
}
