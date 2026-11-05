<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockSettlement;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SettlementCalculated;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

final readonly class TriggerSettlementAction
{
    public function __construct(
        private DatabaseManager $database,
        private StoreSettlementAction $storeSettlement,
    ) {}

    /**
     * A member starts the settlement by hand. Every open entry must be claimed first (GEM-14); the automatic run
     * settles without them instead.
     *
     * @throws NothingToSettle
     * @throws OpenEntriesBlockSettlement
     * @throws OpenSettlementPayments
     * @throws UnbalancedLedger
     *
     * @return Collection<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount, User $trigger): Collection
    {
        if (SharedTransaction::query()->where('shared_account_id', $sharedAccount->id)->whereNull('paid_by')->exists()) {
            throw OpenEntriesBlockSettlement::create();
        }

        $settlement = new Settlement();
        $settlement->triggered_by = $trigger->id;

        $payments = $this->storeSettlement->handle($sharedAccount, $settlement);

        $this->database->connection()->afterCommit(static fn() => Notification::send(
            $sharedAccount->members()->whereKeyNot($trigger->id)->get(),
            new SettlementCalculated($sharedAccount->id, $sharedAccount->name),
        ));

        return $payments;
    }
}
