<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

/**
 * VER-04 own-share view of a user's money for one month: private income and expenses plus the own
 * shares of shared transactions, by the month of the original booking. Transfers and the payer's mirror
 * rows (full amount, linked to a shared transaction) are left out, so shared money is counted once.
 */
final readonly class OwnShareLedger
{
    /**
     * @throws MoneyOverflow
     */
    public function income(User $user, CarbonImmutable $month): Money
    {
        return $this->total($user, $month, TransactionType::Income);
    }

    /**
     * @throws MoneyOverflow
     */
    public function expense(User $user, CarbonImmutable $month): Money
    {
        return $this->total($user, $month, TransactionType::Expense);
    }

    /**
     * @throws MoneyOverflow
     */
    private function total(User $user, CarbonImmutable $month, TransactionType $type): Money
    {
        $from = $month->startOfMonth()->toDateString();
        $until = $month->startOfMonth()->addMonth()->toDateString();

        $private = Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', $type->value)
            ->whereNull('shared_transaction_id')
            ->where('booked_on', '>=', $from)
            ->where('booked_on', '<', $until)
            ->sum('amount_cents');

        $shared = DB::table('shared_transaction_shares')
            ->join('shared_transactions', 'shared_transactions.id', '=', 'shared_transaction_shares.shared_transaction_id')
            ->where('shared_transaction_shares.user_id', $user->id)
            ->where('shared_transactions.type', $type->value)
            ->where('shared_transactions.booked_on', '>=', $from)
            ->where('shared_transactions.booked_on', '<', $until)
            ->sum('shared_transaction_shares.share_cents');

        return Money::ofCents(new Fluent(['cents' => $private])->integer('cents'))
            ->plus(Money::ofCents(new Fluent(['cents' => $shared])->integer('cents')));
    }
}
