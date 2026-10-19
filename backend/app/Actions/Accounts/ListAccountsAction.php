<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class ListAccountsAction
{
    /**
     * The main account comes first, then accounts by name. A user owns only a handful of accounts and the UI
     * needs all of them at once (account picker), so the list is not paginated.
     *
     * @return Collection<int, Account>
     */
    public function handle(User $user, bool $includeArchived): Collection
    {
        $query = $user->accounts()
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id');

        if (! $includeArchived) {
            $query->whereNull('archived_at');
        }

        return $query->get();
    }
}
