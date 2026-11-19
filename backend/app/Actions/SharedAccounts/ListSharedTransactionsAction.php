<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListSharedTransactionsAction
{
    /**
     * Newest first. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SharedTransaction>
     */
    public function handle(SharedAccount $sharedAccount, int $perPage): LengthAwarePaginator
    {
        return $sharedAccount->transactions()
            ->with(['category', 'shares', 'cardHolder'])
            ->orderByDesc('booked_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
