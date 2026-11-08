<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementMinimizer;
use App\Domain\SharedAccounts\SharedAccountBalances;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

final readonly class ComputeSharedAccountBalancesAction
{
    public function __construct(private SettlementMinimizer $settlementMinimizer) {}

    /**
     * Net = paid - own shares for expenses; income counts the other way round.
     * Every current member is listed, even with a zero balance. Former members
     * who still appear in booked transactions are listed too, so the nets add up
     * to zero. Keys are sorted by user id.
     *
     * Entries with an open payer count nowhere until a member claims them (GEM-11); only their number is reported.
     * Entries the pot paid (GEM-17) have no payer either, but they are not open and change no net (GEM-05).
     *
     * Confirmed settlement payments count (Requirements §8 assumption 5): the payer's net goes up and
     * the recipient's net goes down by the amount. Paid but unconfirmed payments change nothing.
     *
     * @throws UnbalancedLedger
     */
    public function handle(SharedAccount $sharedAccount): SharedAccountBalances
    {
        $net = [];

        foreach ($sharedAccount->members()->orderBy('users.id')->get() as $member) {
            $net[$member->id] = 0;
        }

        $income = TransactionType::Income->value;

        $paid = DB::table('shared_transactions')
            ->where('shared_account_id', $sharedAccount->id)
            ->whereNotNull('paid_by')
            ->groupBy('paid_by')
            ->selectRaw('paid_by as user_id, SUM(CASE WHEN type = ? THEN -amount_cents ELSE amount_cents END) as cents', [$income])
            ->get();

        $owed = DB::table('shared_transaction_shares')
            ->join('shared_transactions', 'shared_transactions.id', '=', 'shared_transaction_shares.shared_transaction_id')
            ->where('shared_transactions.shared_account_id', $sharedAccount->id)
            ->whereNotNull('shared_transactions.paid_by')
            ->groupBy('shared_transaction_shares.user_id')
            ->selectRaw('shared_transaction_shares.user_id as user_id, SUM(CASE WHEN shared_transactions.type = ? THEN share_cents ELSE -share_cents END) as cents', [$income])
            ->get();

        $confirmedPayments = DB::table('settlement_payments')
            ->join('settlements', 'settlements.id', '=', 'settlement_payments.settlement_id')
            ->where('settlements.shared_account_id', $sharedAccount->id)
            ->whereNotNull('settlement_payments.confirmed_at');

        $sent = (clone $confirmedPayments)
            ->groupBy('settlement_payments.from_user_id')
            ->selectRaw('settlement_payments.from_user_id as user_id, SUM(settlement_payments.amount_cents) as cents')
            ->get();

        $received = (clone $confirmedPayments)
            ->groupBy('settlement_payments.to_user_id')
            ->selectRaw('settlement_payments.to_user_id as user_id, -SUM(settlement_payments.amount_cents) as cents')
            ->get();

        foreach ([...$paid, ...$owed, ...$sent, ...$received] as $row) {
            $balance = new Fluent(get_object_vars($row));
            $userId = $balance->integer('user_id');
            $net[$userId] = ($net[$userId] ?? 0) + $balance->integer('cents');
        }

        ksort($net);

        $openEntryCount = SharedTransaction::query()
            ->where('shared_account_id', $sharedAccount->id)
            ->open()
            ->count();

        return new SharedAccountBalances($net, $this->settlementMinimizer->minimize($net), $openEntryCount);
    }
}
