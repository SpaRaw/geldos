<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\User;

final readonly class CreateMainAccountAction
{
    public function handle(User $user): Account
    {
        $account = $user->accounts()->make(['name' => trans('accounts.main_name')]);
        $account->is_main = true;
        $account->save();

        return $account;
    }
}
