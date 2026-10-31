<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementTransfer;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;

final readonly class StoreSettlementAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputeSharedAccountBalancesAction $computeBalances,
    ) {}

    /**
     * Stores the given settlement with the minimized payments over the current nets. The caller sets
     * who triggered it (`triggered_by`, null for the automatic run). The account row is locked so two
     * runs at once cannot create two settlements.
     *
     * @throws NothingToSettle
     * @throws OpenSettlementPayments
     * @throws UnbalancedLedger
     *
     * @return Collection<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount, Settlement $settlement): Collection
    {
        return $this->database->transaction(function () use ($sharedAccount, $settlement): Collection {
            SharedAccount::query()->whereKey($sharedAccount->id)->lockForUpdate()->sole();

            $hasOpenPayments = SettlementPayment::query()
                ->whereNull('confirmed_at')
                ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $sharedAccount->id))
                ->exists();

            if ($hasOpenPayments) {
                throw OpenSettlementPayments::create();
            }

            $debts = $this->computeBalances->handle($sharedAccount)->debts;

            if ($debts === []) {
                throw NothingToSettle::create();
            }

            $settlement->shared_account_id = $sharedAccount->id;
            $settlement->save();

            $settlement->payments()->saveMany(array_map(
                static fn(SettlementTransfer $debt): SettlementPayment => new SettlementPayment([
                    'from_user_id' => $debt->fromUserId,
                    'to_user_id' => $debt->toUserId,
                    'amount_cents' => $debt->cents,
                ]),
                $debts,
            ));

            return $settlement->payments()->with('recipient')->get();
        });
    }
}
