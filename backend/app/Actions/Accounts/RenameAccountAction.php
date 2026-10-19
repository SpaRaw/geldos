<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;

final readonly class RenameAccountAction
{
    public function handle(Account $account, string $name): Account
    {
        $account->update(['name' => $name]);

        return $account;
    }
}
