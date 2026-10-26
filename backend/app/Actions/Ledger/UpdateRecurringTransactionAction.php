<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Models\RecurringTransaction;

final readonly class UpdateRecurringTransactionAction
{
    /**
     * Changes the rule only. Transactions it already generated stay as they are, so only future occurrences differ.
     *
     * @param array<string, mixed> $changes validated attributes only
     */
    public function handle(RecurringTransaction $rule, array $changes): RecurringTransaction
    {
        $rule->update($changes);

        return $rule->load('category');
    }
}
