<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Domain\Ledger\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Loads the income, expense and transfer totals next to the accounts, so lists need no query per account.
 */
final readonly class BalanceTotals
{
    /**
     * @param Builder<Account> $accounts
     */
    public function addTo(Builder $accounts): void
    {
        $accounts
            ->withSum(['transactions as income_total_cents' => $this->ofType(TransactionType::Income)], 'amount_cents')
            ->withSum(['transactions as expense_total_cents' => $this->ofType(TransactionType::Expense)], 'amount_cents')
            ->withSum(['incomingTransfers as transfers_in_total_cents' => $this->ofType(TransactionType::Transfer)], 'amount_cents')
            ->withSum(['transactions as transfers_out_total_cents' => $this->ofType(TransactionType::Transfer)], 'amount_cents');
    }

    /**
     * @return Closure(Builder<Transaction>): Builder<Transaction>
     */
    private function ofType(TransactionType $type): Closure
    {
        return static fn(Builder $query): Builder => $query->where('type', $type);
    }
}
