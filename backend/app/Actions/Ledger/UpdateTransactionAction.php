<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\Transaction;

final readonly class UpdateTransactionAction
{
    /**
     * @param array<string, mixed> $changes validated attributes only
     */
    public function handle(Transaction $transaction, array $changes): Transaction
    {
        $transaction->update($changes);

        return $transaction->load('category');
    }
}
