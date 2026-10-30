<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListSettlementPaymentsAction
{
    /**
     * Unconfirmed payments only, oldest first. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SettlementPayment> with `recipient` loaded
     */
    public function handle(SharedAccount $sharedAccount, int $perPage): LengthAwarePaginator
    {
        return SettlementPayment::query()
            ->whereNull('confirmed_at')
            ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $sharedAccount->id))
            ->with('recipient')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
