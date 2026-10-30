<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;

final readonly class LockSharedAccount
{
    /**
     * Serializes share-writing and leaving per account. Call it first inside a database transaction.
     */
    public function handle(int $sharedAccountId): void
    {
        SharedAccount::query()->whereKey($sharedAccountId)->lockForUpdate()->firstOrFail();
    }
}
