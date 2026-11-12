<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Models\Transaction;

final readonly class DeleteTransactionAction
{
    /**
     * @throws BookIsClosed
     */
    public function handle(Transaction $transaction): void
    {
        if ($transaction->isClosed()) {
            throw BookIsClosed::create();
        }

        $transaction->delete();
    }
}
