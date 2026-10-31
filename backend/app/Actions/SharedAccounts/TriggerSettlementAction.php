<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class TriggerSettlementAction
{
    public function __construct(private StoreSettlementAction $storeSettlement) {}

    /**
     * A member starts the settlement by hand.
     *
     * @throws NothingToSettle
     * @throws OpenSettlementPayments
     * @throws UnbalancedLedger
     *
     * @return Collection<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount, User $trigger): Collection
    {
        $settlement = new Settlement();
        $settlement->triggered_by = $trigger->id;

        return $this->storeSettlement->handle($sharedAccount, $settlement);
    }
}
