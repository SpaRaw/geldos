<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;

final readonly class UnarchiveAccountAction
{
    public function handle(Account $account): Account
    {
        if ($account->archived_at !== null) {
            $account->archived_at = null;
            $account->save();
        }

        return $account;
    }
}
