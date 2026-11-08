<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedPotMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListPotMovementsAction
{
    /**
     * Movements of all members, newest first, optionally within two inclusive days. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SharedPotMovement>
     */
    public function handle(SharedAccount $sharedAccount, string $from, string $to, int $perPage): LengthAwarePaginator
    {
        return SharedPotMovement::query()
            ->whereIn('shared_pot_id', SharedPot::query()->where('shared_account_id', $sharedAccount->id)->select('id'))
            ->when($from !== '', static fn($query) => $query->whereDate('booked_on', '>=', $from))
            ->when($to !== '', static fn($query) => $query->whereDate('booked_on', '<=', $to))
            ->orderByDesc('booked_on')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
