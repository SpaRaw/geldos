<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Domain\Shared\Money;
use App\Models\Account;
use App\Models\User;

final readonly class CreateAccountAction
{
    public function handle(User $user, string $name, Money $openingBalance): Account
    {
        return $user->accounts()->create([
            'name' => $name,
            'opening_balance_cents' => $openingBalance->cents(),
        ]);
    }
}
