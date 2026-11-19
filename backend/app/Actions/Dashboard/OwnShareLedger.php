<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Domain\Dashboard\CategoryTotal;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

/**
 * VER-04 own-share view of a user's money: private income and expenses plus the own shares of shared
 * transactions, by the day of the original booking. Transfers and the payer's mirror rows (full amount,
 * linked to a shared transaction) are left out, so shared money is counted once. The rows a confirmed
 * settlement payment books into the private accounts (the payer's expense and the recipient's refund) are
 * left out too: they move money between members, the own share was counted with the shared transaction.
 * The rows of pot contributions and payouts are left out as well (GEM-18): they move the member's own money.
 */
final readonly class OwnShareLedger
{
    /**
     * @throws MoneyOverflow
     */
    public function income(User $user, CarbonImmutable $month): Money
    {
        return $this->total($user, $month->startOfMonth(), $month->endOfMonth(), TransactionType::Income);
    }

    /**
     * @throws MoneyOverflow
     */
    public function expense(User $user, CarbonImmutable $month): Money
    {
        return $this->total($user, $month->startOfMonth(), $month->endOfMonth(), TransactionType::Expense);
    }

    /**
     * DAS-01: own contributions minus own payouts of the month, by booking day. Negative when more was paid out.
     */
    public function netContributions(User $user, CarbonImmutable $month): Money
    {
        $cents = DB::table('shared_pot_movements')
            ->where('user_id', $user->id)
            ->where('booked_on', '>=', $month->startOfMonth()->toDateString())
            ->where('booked_on', '<', $month->endOfMonth()->addDay()->toDateString())
            ->selectRaw('SUM(CASE WHEN kind = ? THEN amount_cents ELSE -amount_cents END) as cents', [PotMovementKind::Contribution->value])
            ->value('cents');

        return Money::ofCents(new Fluent(['cents' => $cents])->integer('cents'));
    }

    /**
     * @throws MoneyOverflow
     *
     * @return list<CategoryTotal> unordered, one entry per category
     */
    public function incomeByCategory(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->byCategory($user, $from, $to, TransactionType::Income);
    }

    /**
     * @throws MoneyOverflow
     *
     * @return list<CategoryTotal> unordered, one entry per category
     */
    public function expenseByCategory(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->byCategory($user, $from, $to, TransactionType::Expense);
    }

    /**
     * @throws MoneyOverflow
     */
    private function total(User $user, CarbonImmutable $from, CarbonImmutable $to, TransactionType $type): Money
    {
        $private = $this->privateRows($user, $from, $to, $type)->sum('transactions.amount_cents');
        $shared = $this->shareRows($user, $from, $to, $type, withSharedPaid: false)->sum('shared_transaction_shares.share_cents');

        return Money::ofCents(new Fluent(['cents' => $private])->integer('cents'))
            ->plus(Money::ofCents(new Fluent(['cents' => $shared])->integer('cents')));
    }

    /**
     * @throws MoneyOverflow
     *
     * @return list<CategoryTotal>
     */
    private function byCategory(User $user, CarbonImmutable $from, CarbonImmutable $to, TransactionType $type): array
    {
        $private = $this->privateRows($user, $from, $to, $type)
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw('categories.id as category_id, categories.name as category_name, SUM(transactions.amount_cents) as cents')
            ->groupBy('categories.id', 'categories.name')
            ->get();
        $shared = $this->shareRows($user, $from, $to, $type, withSharedPaid: true)
            ->join('categories', 'categories.id', '=', 'shared_transactions.category_id')
            ->selectRaw('categories.id as category_id, categories.name as category_name, SUM(shared_transaction_shares.share_cents) as cents')
            ->groupBy('categories.id', 'categories.name')
            ->get();

        $totals = [];

        foreach ($private->concat($shared) as $row) {
            $columns = new Fluent((array) $row);
            $categoryId = $columns->integer('category_id');
            $cents = Money::ofCents($columns->integer('cents'));

            $totals[$categoryId] = new CategoryTotal(
                $categoryId,
                $columns->string('category_name')->toString(),
                array_key_exists($categoryId, $totals) ? $totals[$categoryId]->total->plus($cents) : $cents,
            );
        }

        return array_values($totals);
    }

    /**
     * Both bounds are inclusive days. The upper bound is compared as "before the next day" because SQLite
     * keeps a time part on dates, so `<= to` would drop the last day there.
     */
    private function privateRows(User $user, CarbonImmutable $from, CarbonImmutable $to, TransactionType $type): Builder
    {
        return DB::table('transactions')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', $type->value)
            ->whereNull('transactions.shared_transaction_id')
            ->whereNull('transactions.settlement_payment_id')
            ->whereNull('transactions.shared_pot_movement_id')
            ->where('transactions.booked_on', '>=', $from->toDateString())
            ->where('transactions.booked_on', '<', $to->addDay()->toDateString());
    }

    /**
     * Open entries are never counted. The own share of a booking the shared account paid (GEM-25) counts in the category
     * stats (VER-04, DAS-03), not in free money (DAS-01): `$withSharedPaid`.
     */
    private function shareRows(User $user, CarbonImmutable $from, CarbonImmutable $to, TransactionType $type, bool $withSharedPaid): Builder
    {
        return DB::table('shared_transaction_shares')
            ->join('shared_transactions', 'shared_transactions.id', '=', 'shared_transaction_shares.shared_transaction_id')
            ->where('shared_transaction_shares.user_id', $user->id)
            ->where(static fn(Builder $paid): Builder => $withSharedPaid
                ? $paid->whereNotNull('shared_transactions.paid_by')->orWhereIn('shared_transactions.payment_method', SharedPaymentMethod::paidBySharedValues())
                : $paid->whereNotNull('shared_transactions.paid_by'))
            ->where('shared_transactions.type', $type->value)
            ->where('shared_transactions.booked_on', '>=', $from->toDateString())
            ->where('shared_transactions.booked_on', '<', $to->addDay()->toDateString());
    }
}
