<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\Transaction;

final readonly class DeleteTransactionAction
{
    public function handle(Transaction $transaction): void
    {
        $transaction->delete();
    }
}
