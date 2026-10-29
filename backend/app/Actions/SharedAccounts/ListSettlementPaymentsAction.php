<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use Illuminate\Database\Eloquent\Collection;

final readonly class ListSettlementPaymentsAction
{
    /**
     * Unconfirmed payments only. A shared account has few members, so the list stays small.
     *
     * @return Collection<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount): Collection
    {
        return SettlementPayment::query()
            ->whereNull('confirmed_at')
            ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $sharedAccount->id))
            ->with('recipient')
            ->orderBy('id')
            ->get();
    }
}
