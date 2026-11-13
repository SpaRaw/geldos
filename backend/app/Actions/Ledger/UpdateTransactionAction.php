<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Models\Transaction;

final readonly class UpdateTransactionAction
{
    /**
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BookIsClosed
     */
    public function handle(Transaction $transaction, array $changes): Transaction
    {
        if ($transaction->isClosed()) {
            throw BookIsClosed::create();
        }

        $transaction->update(PaymentAttributes::applyTo($changes));

        return $transaction->load('category');
    }
}
