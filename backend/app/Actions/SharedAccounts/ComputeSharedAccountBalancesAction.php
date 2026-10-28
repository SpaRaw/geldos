<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementMinimizer;
use App\Domain\SharedAccounts\SharedAccountBalances;
use App\Models\SharedAccount;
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
            ->groupBy('paid_by')
            ->selectRaw('paid_by as user_id, SUM(CASE WHEN type = ? THEN -amount_cents ELSE amount_cents END) as cents', [$income])
            ->get();

        $owed = DB::table('shared_transaction_shares')
            ->join('shared_transactions', 'shared_transactions.id', '=', 'shared_transaction_shares.shared_transaction_id')
            ->where('shared_transactions.shared_account_id', $sharedAccount->id)
            ->groupBy('shared_transaction_shares.user_id')
            ->selectRaw('shared_transaction_shares.user_id as user_id, SUM(CASE WHEN shared_transactions.type = ? THEN share_cents ELSE -share_cents END) as cents', [$income])
            ->get();

        foreach ([...$paid, ...$owed] as $row) {
            $balance = new Fluent(get_object_vars($row));
            $userId = $balance->integer('user_id');
            $net[$userId] = ($net[$userId] ?? 0) + $balance->integer('cents');
        }

        ksort($net);

        return new SharedAccountBalances($net, $this->settlementMinimizer->minimize($net));
    }
}
