<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedTransaction;

final readonly class DeleteSharedTransactionAction
{
    public function handle(SharedTransaction $sharedTransaction): void
    {
        $sharedTransaction->delete();
    }
}
