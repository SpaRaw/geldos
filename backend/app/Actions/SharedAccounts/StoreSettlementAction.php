<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementTransfer;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;

final readonly class StoreSettlementAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputeSharedAccountBalancesAction $computeBalances,
    ) {}

    /**
     * Closes the open book (ABS-01, ABS-02): stores the given settlement with the minimized payments over the nets
     * of the book, freezes the current members as its snapshot and assigns the booked rows to it. Nothing to pay
     * or no row at all still closes the book with zero payments. The caller sets who triggered it (`triggered_by`,
     * null for the automatic run). With `$createdBefore` only rows created before that instant close (the
     * automatic run, GEM-08). Open entries never close (GEM-14). The account row is locked so two runs at once
     * cannot create two settlements.
     *
     * @throws OpenSettlementPayments
     * @throws UnbalancedLedger
     *
     * @return Collection<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount, Settlement $settlement, ?CarbonImmutable $createdBefore = null): Collection
    {
        return $this->database->transaction(function () use ($sharedAccount, $settlement, $createdBefore): Collection {
            SharedAccount::query()->whereKey($sharedAccount->id)->lockForUpdate()->sole();

            $hasOpenPayments = SettlementPayment::query()
                ->whereNull('confirmed_at')
                ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $sharedAccount->id))
                ->exists();

            if ($hasOpenPayments) {
                throw OpenSettlementPayments::create();
            }

            $debts = $this->computeBalances->handle($sharedAccount, $createdBefore)->debts;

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

            $settlement->members()->attach($sharedAccount->members()->pluck('users.id')->all());

            SharedTransaction::query()
                ->where('shared_account_id', $sharedAccount->id)
                ->inOpenBook()
                ->when($createdBefore, static fn($query) => $query->where('created_at', '<', $createdBefore))
                ->where(static fn($query) => $query->whereNotNull('paid_by')->orWhere('paid_from_pot', true))
                ->toBase()
                ->update(['settlement_id' => $settlement->id]);

            return $settlement->payments()->with('recipient')->get();
        });
    }
}
