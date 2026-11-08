<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListAccountsAction
{
    public function __construct(private BalanceTotals $balanceTotals) {}

    /**
     * The main account comes first, then accounts by name. The page size is capped by the caller (at most 100,
     * which holds the accounts of any normal user on a single page).
     *
     * @return LengthAwarePaginator<int, Account>
     */
    public function handle(User $user, bool $includeArchived, int $perPage): LengthAwarePaginator
    {
        $query = $user->accounts()
            ->with('cardDigits')
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id');

        $this->balanceTotals->addTo($query->getQuery());

        if (! $includeArchived) {
            $query->whereNull('archived_at');
        }

        return $query->paginate($perPage);
    }
}
