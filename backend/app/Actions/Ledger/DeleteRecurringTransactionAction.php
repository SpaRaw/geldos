<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\RecurringTransaction;

final readonly class DeleteRecurringTransactionAction
{
    /**
     * Stops generation. Transactions already generated are independent rows and stay.
     */
    public function handle(RecurringTransaction $rule): void
    {
        $rule->delete();
    }
}
