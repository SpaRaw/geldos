<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListSharedAccountsAction
{
    /**
     * Accounts the user is a member of, by name. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, SharedAccount>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return SharedAccount::query()
            ->whereHas('members', static fn($members) => $members->whereKey($user->id))
            ->withBankBalance()
            ->with(['members', 'cards.holder'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
