<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;

final readonly class UpdateSharedAccountAction
{
    /**
     * @param array<string, mixed> $changes validated attributes only
     */
    public function handle(SharedAccount $sharedAccount, array $changes): SharedAccount
    {
        $sharedAccount->update($changes);

        return $sharedAccount->load('members');
    }
}
