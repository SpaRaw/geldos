<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementMinimizer;
use App\Domain\SharedAccounts\SharedAccountBalances;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Carbon\CarbonImmutable;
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
     * Only the open book counts (ABS-01): a settlement moves its bookings out of it, so settlement payments
     * change no net. With `$createdBefore` only bookings created before that instant count, which is the part of
     * the open book an automatic run closes (GEM-08).
     *
     * @throws UnbalancedLedger
     */
    public function handle(SharedAccount $sharedAccount, ?CarbonImmutable $createdBefore = null): SharedAccountBalances
    {
        $net = [];

        foreach ($sharedAccount->members()->orderBy('users.id')->get() as $member) {
            $net[$member->id] = 0;
        }

        $income = TransactionType::Income->value;

        $paid = DB::table('shared_transactions')
            ->where('shared_account_id', $sharedAccount->id)
            ->whereNull('settlement_id')
            ->when($createdBefore, static fn($query) => $query->where('created_at', '<', $createdBefore))
            ->whereNotNull('paid_by')
            ->groupBy('paid_by')
            ->selectRaw('paid_by as user_id, SUM(CASE WHEN type = ? THEN -amount_cents ELSE amount_cents END) as cents', [$income])
            ->get();

        $owed = DB::table('shared_transaction_shares')
            ->join('shared_transactions', 'shared_transactions.id', '=', 'shared_transaction_shares.shared_transaction_id')
            ->where('shared_transactions.shared_account_id', $sharedAccount->id)
            ->whereNull('shared_transactions.settlement_id')
            ->when($createdBefore, static fn($query) => $query->where('shared_transactions.created_at', '<', $createdBefore))
            ->whereNotNull('shared_transactions.paid_by')
            ->groupBy('shared_transaction_shares.user_id')
            ->selectRaw('shared_transaction_shares.user_id as user_id, SUM(CASE WHEN shared_transactions.type = ? THEN share_cents ELSE -share_cents END) as cents', [$income])
            ->get();

        foreach ([...$paid, ...$owed] as $row) {
            $balance = new Fluent(get_object_vars($row));
            $userId = $balance->integer('user_id');
            $net[$userId] = ($net[$userId] ?? 0) + $balance->integer('cents');
        }

        ksort($net);

        $openEntryCount = SharedTransaction::query()
            ->where('shared_account_id', $sharedAccount->id)
            ->inOpenBook()
            ->open()
            ->count();

        return new SharedAccountBalances($net, $this->settlementMinimizer->minimize($net), $openEntryCount);
    }
}
